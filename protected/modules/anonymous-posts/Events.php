<?php

namespace humhub\modules\anonymousPosts;

use humhub\modules\anonymousPosts\models\AnonymousAuthor;
use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\anonymousPosts\widgets\AnonymousToggle;
use humhub\modules\anonymousPosts\widgets\OwnCommentEditLink;
use humhub\modules\anonymousPosts\widgets\OwnPostDeleteLink;
use humhub\modules\anonymousPosts\widgets\OwnPostEditLink;
use humhub\modules\comment\helpers\IdHelper;
use humhub\modules\comment\models\Comment;
use humhub\modules\comment\widgets\CommentControls;
use humhub\modules\comment\widgets\Form as CommentForm;
use humhub\modules\content\models\Content;
use humhub\modules\content\widgets\WallCreateContentFormFooter;
use humhub\modules\content\widgets\WallEntryControls;
use humhub\modules\file\models\File;
use humhub\modules\notification\jobs\SendBulkNotification;
use humhub\modules\notification\jobs\SendNotification;
use humhub\modules\post\models\Post;
use humhub\modules\post\widgets\Form as PostForm;
use humhub\modules\ui\menu\MenuLink;
use humhub\modules\ui\menu\widgets\Menu;
use Yii;
use yii\base\ActionEvent;
use yii\base\Event;
use yii\base\ModelEvent;
use yii\base\WidgetEvent;
use yii\helpers\Url;
use yii\queue\PushEvent;
use yii\web\ForbiddenHttpException;

class Events
{
    public static function onPostFormFooterRun(WidgetEvent $event): void
    {
        /** @var WallCreateContentFormFooter $footer */
        $footer = $event->sender;

        if ($footer->wallCreateContentForm instanceof PostForm) {
            $event->result = AnonymousToggle::widget([
                'id' => 'anonymousPost' . ($footer->wallCreateContentForm->isModal ? 'Modal' : ''),
                'container' => $footer->contentContainer,
            ]) . $event->result;
        }
    }

    public static function onCommentFormRun(WidgetEvent $event): void
    {
        /** @var CommentForm $form */
        $form = $event->sender;

        $position = strrpos((string)$event->result, '</form>');
        if ($position === false) {
            // The user cannot comment
            return;
        }

        $toggle = AnonymousToggle::widget([
            'id' => 'anonymousComment' . IdHelper::getId($form->content, $form->parentComment),
            'container' => $form->content->container,
            'isComment' => true,
            'checked' => AnonymityService::isRequested() || self::hasWrittenAnonymously($form->content, $form->parentComment),
        ]);

        $event->result = substr_replace($event->result, $toggle, $position, 0);
    }

    /**
     * Authors who answer below their own anonymous entry would easily reveal themselves
     */
    private static function hasWrittenAnonymously(Content $content, ?Comment $parentComment): bool
    {
        return AnonymityService::isWrittenByCurrentUser($content->object_model, $content->object_id)
            || ($parentComment !== null && AnonymityService::isWrittenByCurrentUser(Comment::getObjectModel(), $parentComment->id));
    }

    public static function onAfterValidate(Event $event): void
    {
        /** @var Post|Comment $record */
        $record = $event->sender;

        if (AnonymityService::mustBeAnonymous($record)
            && ($obstacle = AnonymityService::getObstacle($record)) !== null) {
            $record->addError('message', $obstacle);
        }
    }

    public static function onBeforeInsert(ModelEvent $event): void
    {
        /** @var Post|Comment $record */
        $record = $event->sender;

        // Note: `created_by` was already set to the current user here
        if (!AnonymityService::mustBeAnonymous($record)) {
            return;
        }

        if (($obstacle = AnonymityService::getObstacle($record)) !== null) {
            // The validation was skipped
            throw new ForbiddenHttpException($obstacle);
        }

        AnonymityService::anonymize($record);
    }

    /**
     * Posts: the content record is inserted, and notifications are sent, after the post itself was inserted
     */
    public static function onBeforeContentInsert(ModelEvent $event): void
    {
        /** @var Content $content */
        $content = $event->sender;

        if (($authorId = AnonymityService::getPendingAuthorId($content)) !== null) {
            AnonymityService::maskColumns($content);
            AnonymityService::linkAuthor($content->object_model, $content->object_id, $authorId);
        }
    }

    /**
     * Comments: the record is refreshed between its insert and sending the notifications
     */
    public static function onCommentRefresh(Event $event): void
    {
        /** @var Comment $comment */
        $comment = $event->sender;

        if (($authorId = AnonymityService::getPendingAuthorId($comment)) !== null) {
            AnonymityService::linkAuthor($comment::getObjectModel(), $comment->id, $authorId);
        }
    }

    public static function onAfterInsert(Event $event): void
    {
        /** @var Post|Comment $record */
        $record = $event->sender;

        if (($authorId = AnonymityService::getPendingAuthorId($record)) !== null) {
            AnonymityService::finishSaving($record);
            AnonymityService::touch($record, $authorId);
            // Get notified about answers, like every other author
            $record->content->getModel()->follow($authorId);
        }
    }

    public static function onBeforeUpdate(ModelEvent $event): void
    {
        /** @var Post|Comment $record */
        $record = $event->sender;

        if (AnonymityService::isWrittenByCurrentUser($record::getObjectModel(), $record->id)) {
            AnonymityService::maskColumns($record, ['updated_by']);
            AnonymityService::touch($record, (int)Yii::$app->user->id);
        }
    }

    public static function onBeforeContentUpdate(ModelEvent $event): void
    {
        /** @var Content $content */
        $content = $event->sender;

        if (AnonymityService::isWrittenByCurrentUser($content->object_model, $content->object_id)) {
            AnonymityService::maskColumns($content, ['updated_by']);
        }
    }

    public static function onAfterDelete(Event $event): void
    {
        /** @var Post|Comment $record */
        $record = $event->sender;

        AnonymousAuthor::deleteAll(['object_model' => $record::getObjectModel(), 'object_id' => $record->id]);
    }

    /**
     * Do not notify authors about their own anonymous entries: core only skips the visible author
     */
    public static function onBeforeQueuePush(PushEvent $event): void
    {
        $authorId = AnonymityService::getAuthorIdBeingSaved();
        if ($authorId === null) {
            return;
        }

        if ($event->job instanceof SendNotification && $event->job->recipientId == $authorId) {
            $event->handled = true;
        } elseif ($event->job instanceof SendBulkNotification) {
            $query = $event->job->query;
            foreach ([$query, ...array_column($query->union ?? [], 'query')] as $part) {
                $part->andWhere(['!=', 'user.id', $authorId]);
            }
        }
    }

    public static function onAfterRequest(): void
    {
        AnonymityService::maskFiles();
    }

    public static function onWallEntryControlsInit(Event $event): void
    {
        /** @var WallEntryControls $menu */
        $menu = $event->sender;

        if (!$menu->object instanceof Post) {
            return;
        }

        if (Yii::$app->user->impersonation->isActive()) {
            // Authors follow their anonymous post, the switch would tell the administrator
            $menu->renderOptions->disableControlsEntrySwitchNotification();
        }

        if (!$menu->object->content->canEdit() && AnonymityService::canManageOwn($menu->object)) {
            $menu->addWidget(OwnPostEditLink::class, ['model' => $menu->object], ['sortOrder' => 100]);
            $menu->addWidget(OwnPostDeleteLink::class, ['content' => $menu->object], ['sortOrder' => 300]);
        }

        self::addLookupLink($menu, $menu->object);
    }

    public static function onCommentControlsInit(Event $event): void
    {
        /** @var CommentControls $menu */
        $menu = $event->sender;
        $comment = $menu->comment;

        if (AnonymityService::canManageOwn($comment)) {
            if (!$comment->canEdit()) {
                $menu->addEntry(new OwnCommentEditLink(['sortOrder' => 200, 'comment' => $comment]));
            }
            if (!$comment->canDelete()) {
                $menu->addEntry(new MenuLink([
                    'label' => Yii::t('CommentModule.base', 'Delete'),
                    'icon' => 'delete',
                    'url' => '#',
                    'htmlOptions' => [
                        'data-action-click' => 'delete',
                        'data-content-delete-url' => Url::to(['/anonymous-posts/own/delete-comment', 'id' => $comment->id]),
                    ],
                    'sortOrder' => 300,
                ]));
            }
        }

        self::addLookupLink($menu, $comment);
    }

    private static function addLookupLink(Menu $menu, Post|Comment $record): void
    {
        if (AnonymityService::canLookup($record)) {
            $menu->addEntry(new MenuLink([
                'label' => Yii::t('AnonymousPostsModule.base', 'Look up author'),
                'icon' => 'user-secret',
                'url' => '#',
                'htmlOptions' => [
                    'data-action-click' => 'ui.modal.load',
                    'data-action-url' => Url::to([
                        '/anonymous-posts/lookup/index',
                        'type' => $record instanceof Post ? 'post' : 'comment',
                        'id' => $record->id,
                    ]),
                ],
                'sortOrder' => 900,
            ]));
        }
    }

    /**
     * The stream always deletes through the content controller, which only accepts `created_by`
     */
    public static function onBeforeContentAction(ActionEvent $event): void
    {
        if (!in_array($event->action->id, ['delete', 'delete-id'], true)) {
            return;
        }

        $content = Content::findOne(['id' => (int)Yii::$app->request->post('id')]);
        $post = $content?->object_model === Post::class ? $content->getModel() : null;

        if ($post !== null && !$content->canEdit() && AnonymityService::canManageOwn($post)) {
            self::forward($event, '/anonymous-posts/own/delete-post', ['id' => $post->id]);
        }
    }

    /**
     * Removing a file while editing an entry
     */
    public static function onBeforeFileAction(ActionEvent $event): void
    {
        if ($event->action->id !== 'delete') {
            return;
        }

        $file = File::findOne(['guid' => (string)Yii::$app->request->post('guid')]);
        $record = $file?->getPolymorphicRelation();

        if (($record instanceof Post || $record instanceof Comment)
            && !$file->canDelete() && AnonymityService::canManageOwn($record)) {
            self::forward($event, '/anonymous-posts/own/delete-file', ['guid' => $file->guid]);
        }
    }

    /**
     * Runs another action instead, which does its own CSRF and access checks
     */
    private static function forward(ActionEvent $event, string $route, array $params): void
    {
        $event->isValid = false;
        $event->handled = true;
        Yii::$app->runAction($route, $params);
    }

    public static function onBeforeUserSoftDelete(Event $event): void
    {
        if ($event->sender->guid === AnonymityService::ANONYMOUS_GUID) {
            throw new ForbiddenHttpException(Yii::t(
                'AnonymousPostsModule.base',
                'This account holds all anonymous posts and cannot be deleted while the module "Anonymous Posts" is enabled.',
            ));
        }
    }
}
