<?php

use humhub\components\View;
use humhub\modules\anonymousPosts\models\ContainerSettings;
use humhub\widgets\bootstrap\Button;
use humhub\widgets\form\ActiveForm;

/* @var $this View */
/* @var $model ContainerSettings */
?>
<div class="panel panel-default">
    <div class="panel-heading"><?= Yii::t('AnonymousPostsModule.base', '<strong>Anonymous</strong> posts') ?></div>
    <div class="panel-body">
        <p><?= Yii::t('AnonymousPostsModule.base', 'Members can post and comment in this space without showing their name. Neither you nor other members can see who wrote an anonymous entry. System administrators can look it up, and every lookup is logged. The forms tell members about this.') ?></p>

        <?php $form = ActiveForm::begin(['acknowledge' => true]) ?>
        <?= $form->field($model, 'alwaysAnonymous')->checkbox() ?>
        <?= Button::save()->submit() ?>
        <?php ActiveForm::end() ?>
    </div>
</div>
