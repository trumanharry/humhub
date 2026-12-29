<?php

namespace humhub\modules\anonymousPosts\models;

use humhub\components\ActiveRecord;
use humhub\modules\user\models\User;
use yii\db\ActiveQuery;

/**
 * Links an anonymous post or comment to the member who wrote it.
 *
 * Never show or export this relation, except through [[LookupForm]], which logs the access.
 *
 * @property int $id
 * @property string $object_model
 * @property int $object_id
 * @property int $user_id
 * @property-read User|null $user
 */
class AnonymousAuthor extends ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'anonymous_posts_author';
    }

    public function getUser(): ActiveQuery
    {
        return $this->hasOne(User::class, ['id' => 'user_id']);
    }
}
