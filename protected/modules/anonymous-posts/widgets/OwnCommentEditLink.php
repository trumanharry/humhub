<?php

namespace humhub\modules\anonymousPosts\widgets;

use humhub\modules\comment\widgets\EditLink;
use yii\helpers\Url;

class OwnCommentEditLink extends EditLink
{
    /**
     * @inheritdoc
     */
    public function renderEntry($extraHtmlOptions = [])
    {
        return str_replace(
            Url::to(['/comment/comment/edit', 'id' => $this->comment->id]),
            Url::to(['/anonymous-posts/own/edit-comment', 'id' => $this->comment->id]),
            parent::renderEntry($extraHtmlOptions),
        );
    }
}
