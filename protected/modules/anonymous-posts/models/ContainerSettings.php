<?php

namespace humhub\modules\anonymousPosts\models;

use humhub\modules\anonymousPosts\Module;
use humhub\modules\space\models\Space;
use Yii;
use yii\base\Model;

class ContainerSettings extends Model
{
    public Space $space;

    public $alwaysAnonymous;

    /**
     * @inheritdoc
     */
    public function init()
    {
        parent::init();
        $this->alwaysAnonymous = (bool)$this->settings()->get(Module::SETTING_ALWAYS);
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['alwaysAnonymous'], 'boolean'],
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'alwaysAnonymous' => Yii::t('AnonymousPostsModule.base', 'Make every new post and comment in this space anonymous'),
        ];
    }

    /**
     * @inheritdoc
     */
    public function attributeHints()
    {
        return [
            'alwaysAnonymous' => Yii::t('AnonymousPostsModule.base', 'If this is off, members choose for each post and comment. Existing entries do not change.'),
        ];
    }

    public function save(): bool
    {
        if (!$this->validate()) {
            return false;
        }

        $this->settings()->set(Module::SETTING_ALWAYS, (int)$this->alwaysAnonymous);

        return true;
    }

    private function settings()
    {
        return Yii::$app->getModule('anonymous-posts')->settings->contentContainer($this->space);
    }
}
