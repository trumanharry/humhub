<?php

namespace humhub\modules\anonymousPosts\services;

use humhub\modules\anonymousPosts\models\AnonymousAuthor;
use humhub\modules\anonymousPosts\Module;
use humhub\modules\comment\models\Comment;
use humhub\modules\content\components\ContentContainerActiveRecord;
use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
use humhub\modules\post\models\Post;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use WeakMap;
use Yii;
use yii\base\Exception;

/**
 * Stores anonymous entries under a shared, deactivated "Anonymous" account, so that the real author
 * is unknown to everything which reads `created_by` or `updated_by`: streams, notifications,
 * activities, search, profiles, other modules.
 */
class AnonymityService
{
    /**
     * Name of the request parameter sent by the checkbox
     */
    public const PARAM = 'postAnonymously';

    /**
     * Users cannot choose their GUID, so unlike a username nobody can claim this in advance.
     */
    public const ANONYMOUS_GUID = '7d0c6f0e-5a0b-4a51-9b8e-a90a90a90a90';

    /**
     * @var WeakMap<object, int>|null records being created anonymously => id of the real author
     */
    private static ?WeakMap $pending = null;

    /**
     * @var int|null author of the anonymous entry whose notifications are being sent
     */
    private static ?int $authorIdBeingSaved = null;

    /**
     * @var array[] entries saved by their anonymous author in this request: [object_model, object_id, user_id]
     */
    private static array $touched = [];

    /**
     * Returns the account which holds all anonymous entries. It is deactivated: nobody can log in as
     * it, mention it or send it notifications.
     */
    public static function getAnonymousUser(): User
    {
        return User::findOne(['guid' => self::ANONYMOUS_GUID]) ?? self::createAnonymousUser();
    }

    private static function createAnonymousUser(): User
    {
        $username = 'Anonymous';
        if (User::find()->where(['username' => $username])->exists()) {
            $username .= '-' . substr(self::ANONYMOUS_GUID, 0, 8);
        }

        $user = new User();
        $user->guid = self::ANONYMOUS_GUID;
        $user->username = $username;
        $user->status = User::STATUS_DEACTIVATED;
        $user->visibility = User::VISIBILITY_REGISTERED_ONLY;
        if (!$user->save(false)) {
            throw new Exception('Could not create the anonymous account.');
        }

        $user->profile->user_id = $user->id;
        $user->profile->firstname = 'Anonymous';
        $user->profile->lastname = 'Member';
        $user->profile->save(false);

        return $user;
    }

    public static function isEnabled(?ContentContainerActiveRecord $container): bool
    {
        return $container instanceof Space && $container->moduleManager->isEnabled('anonymous-posts');
    }

    /**
     * @return bool whether all new entries of the space are anonymous
     */
    public static function isAlways(?ContentContainerActiveRecord $container): bool
    {
        if (!self::isEnabled($container)) {
            return false;
        }

        return (bool)Yii::$app->getModule('anonymous-posts')->settings
            ->contentContainer($container)->get(Module::SETTING_ALWAYS);
    }

    /**
     * Streams can be configured to hide content of deactivated accounts, which would hide all anonymous posts
     */
    public static function isSupportedByStream(): bool
    {
        return (bool)Yii::$app->getModule('stream')->showDeactivatedUserContent;
    }

    public static function isRequested(): bool
    {
        return Yii::$app->request instanceof \yii\web\Request
            && (bool)Yii::$app->request->post(self::PARAM);
    }

    /**
     * Checks if a new entry of the current user has to be anonymous
     */
    public static function mustBeAnonymous(Post|Comment $record): bool
    {
        if (!$record->isNewRecord || !Yii::$app->has('user') || Yii::$app->user->isGuest) {
            return false;
        }

        if (!empty($record->created_by) && $record->created_by != Yii::$app->user->id) {
            // Created on behalf of somebody else
            return false;
        }

        return self::isRequested() || self::isAlways($record->content?->container);
    }

    /**
     * Returns why the entry cannot be anonymous. It must then not be saved at all, since it would
     * show the name of an author who expects to be anonymous.
     */
    public static function getObstacle(Post|Comment $record): ?string
    {
        if (!self::isEnabled($record->content?->container) || !self::isSupportedByStream()) {
            return Yii::t('AnonymousPostsModule.base', 'Anonymous posting is not available here. Nothing was posted.');
        }

        if (Yii::$app->user->impersonation->isActive()) {
            return Yii::t('AnonymousPostsModule.base', 'You cannot post anonymously while impersonating another user.');
        }

        // The state of new content is null unless it was chosen, and becomes "published" then
        if ($record instanceof Post && !in_array((int)$record->content->state, [0, Content::STATE_PUBLISHED], true)) {
            return Yii::t('AnonymousPostsModule.base', 'Anonymous posts cannot be saved as a draft or scheduled.');
        }

        return null;
    }

    /**
     * Replaces the author of a new entry before it is inserted
     */
    public static function anonymize(Post|Comment $record): void
    {
        self::$pending ??= new WeakMap();
        self::$pending[$record] = (int)Yii::$app->user->id;
        self::maskColumns($record);

        if ($record instanceof Post) {
            self::$pending[$record->content] = (int)Yii::$app->user->id;
            self::maskColumns($record->content);
            // The real author follows instead, see Events::onAfterInsert()
            $record->autoFollow = false;
        }
    }

    /**
     * Writes the anonymous account into the user columns the record has
     */
    public static function maskColumns(Post|Comment|Content $record, array $columns = ['created_by', 'updated_by']): void
    {
        $id = self::getAnonymousUser()->id;
        foreach ($columns as $column) {
            if ($record->hasAttribute($column)) {
                $record->$column = $id;
            }
        }
    }

    /**
     * @return int|null id of the real author, if the record is being created anonymously right now
     */
    public static function getPendingAuthorId(object $record): ?int
    {
        return self::$pending[$record] ?? null;
    }

    /**
     * Stores the real author. This has to happen before the notifications about the new entry are sent.
     */
    public static function linkAuthor(string $objectModel, int $objectId, int $userId): void
    {
        $key = ['object_model' => $objectModel, 'object_id' => $objectId];

        // The entry is new, so an existing link is a leftover and names somebody else
        $link = AnonymousAuthor::findOne($key) ?? new AnonymousAuthor($key);
        $link->user_id = $userId;
        if (!$link->save()) {
            throw new Exception('Could not store the author of an anonymous entry.');
        }

        self::$authorIdBeingSaved = $userId;
    }

    public static function finishSaving(Post|Comment $record): void
    {
        self::$authorIdBeingSaved = null;
        unset(self::$pending[$record]);
        if ($record instanceof Post) {
            unset(self::$pending[$record->content]);
        }
    }

    public static function getAuthorIdBeingSaved(): ?int
    {
        return self::$authorIdBeingSaved;
    }

    public static function getAuthorLink(Post|Comment $record): ?AnonymousAuthor
    {
        if ($record->isNewRecord) {
            return null;
        }

        return AnonymousAuthor::findOne(['object_model' => $record::getObjectModel(), 'object_id' => $record->id]);
    }

    /**
     * Checks if the current account wrote the entry. For masking only, use [[canManageOwn()]] to
     * grant access.
     */
    public static function isWrittenByCurrentUser(string $objectModel, int $objectId): bool
    {
        return Yii::$app->has('user')
            && !Yii::$app->user->isGuest
            && AnonymousAuthor::find()->where([
                'object_model' => $objectModel,
                'object_id' => $objectId,
                'user_id' => Yii::$app->user->id,
            ])->exists();
    }

    /**
     * Checks if the current user may edit and delete the entry as its anonymous author.
     *
     * Always false while impersonating, otherwise an administrator could find out who wrote an entry
     * without leaving a trace in the lookup log.
     */
    public static function canManageOwn(Post|Comment|null $record): bool
    {
        return $record?->content !== null
            && !$record->isNewRecord
            && self::isWrittenByCurrentUser($record::getObjectModel(), $record->id)
            && !Yii::$app->user->impersonation->isActive()
            && $record->content->getStateService()->isPublished()
            && !$record->content->isArchived()
            && $record->content->canView();
    }

    /**
     * Checks if the current user may look up the author
     */
    public static function canLookup(Post|Comment|null $record): bool
    {
        return $record?->content !== null
            && Yii::$app->user->isAdmin()
            && !Yii::$app->user->impersonation->isActive()
            && self::getAuthorLink($record) !== null
            && $record->content->canView();
    }

    /**
     * Remembers that files may have been attached to the entry by its author in this request
     */
    public static function touch(Post|Comment $record, int $userId): void
    {
        self::$touched[] = [$record::getObjectModel(), $record->id, $userId];
    }

    /**
     * Removes the uploader of all files which authors attached to their anonymous entries.
     * Files are attached after the entry was saved, therefore this runs at the end of the request.
     */
    public static function maskFiles(): void
    {
        foreach (self::$touched as [$objectModel, $objectId, $userId]) {
            foreach (['created_by', 'updated_by'] as $column) {
                File::updateAll(
                    [$column => self::getAnonymousUser()->id],
                    ['object_model' => $objectModel, 'object_id' => $objectId, $column => $userId],
                );
            }
        }

        self::$touched = [];
    }
}
