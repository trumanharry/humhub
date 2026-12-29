<?php

namespace humhub\modules\anonymousPosts\models;

use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\comment\models\Comment;
use humhub\modules\post\models\Post;
use humhub\modules\user\models\User;
use Yii;
use yii\base\Exception;
use yii\base\Model;

/**
 * Looks up the author of an anonymous entry. The only way to do so, as it writes the log.
 */
class LookupForm extends Model
{
    public Post|Comment|null $entry = null;

    public $reason;

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['reason'], 'trim'],
            [['reason'], 'required'],
            [['reason'], 'string', 'max' => 1000],
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'reason' => Yii::t('AnonymousPostsModule.base', 'Reason'),
        ];
    }

    /**
     * Logs the lookup and returns the author. Nothing is returned unless the log entry was stored.
     */
    public function lookup(User $admin): User
    {
        $author = AnonymityService::getAuthorLink($this->entry)?->user;
        if ($author === null) {
            throw new Exception('The entry has no known author.');
        }

        $log = new Lookup([
            'admin_id' => $admin->id,
            'admin_name' => $admin->displayName,
            'object_model' => $this->entry::getObjectModel(),
            'object_id' => $this->entry->id,
            'reason' => $this->reason,
        ]);

        if (!$log->save()) {
            throw new Exception('Could not log the lookup.');
        }

        return $author;
    }
}
