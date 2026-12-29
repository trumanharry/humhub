<?php

namespace humhub\modules\anonymousPosts\widgets;

use humhub\components\Widget;
use humhub\modules\content\widgets\stream\WallStreamEntryWidget;
use humhub\modules\post\models\Post;
use yii\helpers\Url;

class OwnPostEditLink extends Widget
{
    public ?Post $model = null;

    /**
     * @inheritdoc
     */
    public function run()
    {
        return $this->render('@content/widgets/views/editLink', [
            'editUrl' => Url::to(['/anonymous-posts/own/edit-post', 'id' => $this->model->id]),
            'mode' => WallStreamEntryWidget::EDIT_MODE_INLINE,
        ]);
    }
}
