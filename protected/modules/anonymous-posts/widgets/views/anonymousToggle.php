<?php

use humhub\components\View;
use humhub\helpers\Html;
use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\ui\icon\widgets\Icon;

/* @var $this View */
/* @var $id string */
/* @var $isComment bool */
/* @var $isAlways bool */
/* @var $checked bool */

$this->registerCss('
    .anonymous-toggle { margin: 10px 0 0; }
    .anonymous-toggle-comment .form-check-input:not(:checked) ~ .form-text { display: none; }
', [], 'anonymous-toggle');

$notice = Yii::t('AnonymousPostsModule.base', 'Other members will not see your name. System administrators can look up who wrote it, and every lookup is logged.');
?>
<div class="anonymous-toggle<?= $isComment ? ' anonymous-toggle-comment' : ' contentForm_options' ?>">
    <?php if ($isAlways): ?>
        <div class="form-text">
            <?= Icon::get('user-secret') ?>
            <strong><?= Yii::t('AnonymousPostsModule.base', 'Everything you write in this space is anonymous.') ?></strong>
            <?= $notice ?>
        </div>
    <?php else: ?>
        <div class="form-check">
            <?= Html::checkbox(AnonymityService::PARAM, $checked, ['id' => $id, 'class' => 'form-check-input', 'uncheck' => null, 'aria-describedby' => $id . '-notice']) ?>
            <label class="form-check-label" for="<?= $id ?>">
                <?= $isComment
                    ? Yii::t('AnonymousPostsModule.base', 'Comment anonymously')
                    : Yii::t('AnonymousPostsModule.base', 'Post anonymously') ?>
            </label>
            <div class="form-text" id="<?= $id ?>-notice"><?= $notice ?></div>
        </div>
    <?php endif; ?>
</div>
