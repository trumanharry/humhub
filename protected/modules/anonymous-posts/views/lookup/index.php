<?php

use humhub\components\View;
use humhub\modules\anonymousPosts\models\LookupForm;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $this View */
/* @var $model LookupForm */
?>
<?php $form = Modal::beginFormDialog([
    'title' => Yii::t('AnonymousPostsModule.base', '<strong>Look up</strong> author'),
    'footer' => ModalButton::cancel() . ModalButton::danger(Yii::t('AnonymousPostsModule.base', 'Log and show author'))->submit(),
]) ?>
    <p><?= Yii::t('AnonymousPostsModule.base', 'The author was told that this entry is anonymous. Your name, the time and your reason are stored in the lookup log, which all system administrators can read.') ?></p>
    <?= $form->field($model, 'reason')->textarea(['rows' => 3, 'maxlength' => 1000]) ?>
<?php Modal::endFormDialog() ?>
