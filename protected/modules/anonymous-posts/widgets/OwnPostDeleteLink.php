<?php

namespace humhub\modules\anonymousPosts\widgets;

use humhub\components\Widget;
use humhub\modules\post\models\Post;

class OwnPostDeleteLink extends Widget
{
    public ?Post $content = null;

    /**
     * @inheritdoc
     */
    public function run()
    {
        return $this->render('@content/widgets/views/deleteLink', [
            'model' => $this->content->content->object_model,
            'id' => $this->content->content->object_id,
            'isAdmin' => false,
        ]);
    }
}
