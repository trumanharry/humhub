<?php

namespace humhub\modules\anonymousPosts;

use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\content\components\ContentContainerActiveRecord;
use humhub\modules\content\components\ContentContainerModule;
use humhub\modules\space\models\Space;
use Yii;
use yii\helpers\Url;

/**
 * There is no uninstall migration on purpose: disabling the module must not destroy the lookup log
 * or the link between authors and their entries. See docs/README.md for a manual cleanup.
 */
class Module extends ContentContainerModule
{
    public const SETTING_ALWAYS = 'alwaysAnonymous';

    /**
     * @inheritdoc
     */
    public function getContentContainerTypes()
    {
        return [Space::class];
    }

    /**
     * @inheritdoc
     */
    public function enable()
    {
        $result = parent::enable();

        if ($result !== false) {
            AnonymityService::getAnonymousUser();
        }

        return $result;
    }

    /**
     * @inheritdoc
     */
    public function getConfigUrl()
    {
        return Url::to(['/anonymous-posts/admin/index']);
    }

    /**
     * @inheritdoc
     */
    public function getContentContainerConfigUrl(ContentContainerActiveRecord $container)
    {
        return $container->createUrl('/anonymous-posts/container-config/index');
    }

    /**
     * @inheritdoc
     */
    public function getContentContainerDescription(ContentContainerActiveRecord $container)
    {
        return Yii::t('AnonymousPostsModule.base', 'Lets members of this space post and comment without showing their name.');
    }
}
