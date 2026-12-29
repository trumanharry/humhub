<?php

use humhub\components\View;
use humhub\helpers\Html;
use humhub\modules\user\models\User;
use humhub\widgets\modal\Modal;
use humhub\widgets\modal\ModalButton;

/* @var $this View */
/* @var $author User */
?>
<?php Modal::beginDialog([
    'title' => Yii::t('AnonymousPostsModule.base', '<strong>Look up</strong> author'),
    'footer' => ModalButton::cancel(Yii::t('base', 'Close')),
]) ?>
    <p><?= Yii::t('AnonymousPostsModule.base', 'Written by {author}. This lookup was logged.', [
        'author' => Html::tag('strong', Html::containerLink($author)),
    ]) ?></p>
<?php Modal::endDialog() ?>
