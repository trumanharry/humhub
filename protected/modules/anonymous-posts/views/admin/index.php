<?php

use humhub\components\View;
use humhub\helpers\Html;
use humhub\modules\anonymousPosts\models\Lookup;
use humhub\modules\post\models\Post;
use humhub\widgets\bootstrap\Alert;
use humhub\widgets\GridView;
use yii\data\ActiveDataProvider;

/* @var $this View */
/* @var $dataProvider ActiveDataProvider */
/* @var $isSupportedByStream bool */
?>
<div class="panel panel-default">
    <div class="panel-heading"><?= Yii::t('AnonymousPostsModule.base', '<strong>Anonymous</strong> posts') ?></div>
    <div class="panel-body">
        <?php if (!$isSupportedByStream): ?>
            <?= Alert::danger(Yii::t('AnonymousPostsModule.base', 'Anonymous posting is off, because the stream option "showDeactivatedUserContent" is disabled in the configuration file and would hide all anonymous posts.')) ?>
        <?php endif; ?>

        <p><?= Yii::t('AnonymousPostsModule.base', 'Enable this module in each space which should allow anonymous posts. To look up an author, open the menu of the post or comment.') ?></p>

        <h4><?= Yii::t('AnonymousPostsModule.base', 'Lookup log') ?></h4>
        <p class="text-body-secondary"><?= Yii::t('AnonymousPostsModule.base', 'The log does not name the author. Entries cannot be changed or deleted here.') ?></p>

        <?= GridView::widget([
            'dataProvider' => $dataProvider,
            'emptyText' => Yii::t('AnonymousPostsModule.base', 'No author has been looked up yet.'),
            'columns' => [
                [
                    'label' => Yii::t('AnonymousPostsModule.base', 'Date'),
                    'value' => fn(Lookup $log) => Yii::$app->formatter->asDatetime($log->created_at, 'short'),
                ],
                [
                    'label' => Yii::t('AnonymousPostsModule.base', 'Administrator'),
                    'value' => fn(Lookup $log) => $log->admin_name,
                ],
                [
                    'label' => Yii::t('AnonymousPostsModule.base', 'Entry'),
                    'format' => 'raw',
                    'value' => function (Lookup $log) {
                        $label = $log->object_model === Post::class
                            ? Yii::t('AnonymousPostsModule.base', 'Post #{id}', ['id' => $log->object_id])
                            : Yii::t('AnonymousPostsModule.base', 'Comment #{id}', ['id' => $log->object_id]);
                        $entry = $log->getEntry();

                        return $entry === null ? Html::encode($label) : Html::a(Html::encode($label), $entry->getUrl());
                    },
                ],
                [
                    'label' => Yii::t('AnonymousPostsModule.base', 'Reason'),
                    'value' => fn(Lookup $log) => $log->reason,
                ],
            ],
        ]) ?>
    </div>
</div>
