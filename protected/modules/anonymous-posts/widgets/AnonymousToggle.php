<?php

namespace humhub\modules\anonymousPosts\widgets;

use humhub\components\Widget;
use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\content\components\ContentContainerActiveRecord;
use Yii;

/**
 * The "Post anonymously" checkbox, together with the notice that administrators can look up authors
 */
class AnonymousToggle extends Widget
{
    public ?ContentContainerActiveRecord $container = null;
    public bool $isComment = false;
    public bool $checked = false;

    /**
     * @inheritdoc
     */
    public function run()
    {
        if (!AnonymityService::isEnabled($this->container)
            || !AnonymityService::isSupportedByStream()
            || Yii::$app->user->impersonation->isActive()) {
            return '';
        }

        return $this->render('anonymousToggle', [
            'id' => $this->id,
            'isComment' => $this->isComment,
            'isAlways' => AnonymityService::isAlways($this->container),
            'checked' => $this->checked,
        ]);
    }
}
