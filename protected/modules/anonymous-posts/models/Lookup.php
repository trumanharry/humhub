<?php

namespace humhub\modules\anonymousPosts\models;

use humhub\components\ActiveRecord;
use humhub\modules\comment\models\Comment;
use humhub\modules\post\models\Post;

/**
 * Log entry: an administrator looked up who wrote an anonymous entry.
 *
 * @property int $id
 * @property int $admin_id
 * @property string $admin_name name at the time of the lookup
 * @property string $object_model
 * @property int $object_id
 * @property string $reason
 * @property string $created_at
 */
class Lookup extends ActiveRecord
{
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'anonymous_posts_lookup';
    }

    /**
     * @return Post|Comment|null null if the entry was deleted
     */
    public function getEntry(): Post|Comment|null
    {
        return match ($this->object_model) {
            Post::class => Post::findOne(['post.id' => $this->object_id]),
            Comment::class => Comment::findOne(['id' => $this->object_id]),
            default => null,
        };
    }
}
