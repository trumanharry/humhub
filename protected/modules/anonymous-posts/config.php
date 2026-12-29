<?php

use humhub\components\Application;
use humhub\modules\anonymousPosts\Events;
use humhub\modules\anonymousPosts\Module;
use humhub\modules\comment\models\Comment;
use humhub\modules\comment\widgets\CommentControls;
use humhub\modules\comment\widgets\Form as CommentForm;
use humhub\modules\content\controllers\ContentController;
use humhub\modules\content\models\Content;
use humhub\modules\content\widgets\WallCreateContentFormFooter;
use humhub\modules\content\widgets\WallEntryControls;
use humhub\modules\file\controllers\FileController;
use humhub\modules\post\models\Post;
use humhub\modules\user\models\User;
use yii\queue\Queue;

return [
    'id' => 'anonymous-posts',
    'class' => Module::class,
    'namespace' => 'humhub\modules\anonymousPosts',
    'events' => [
        // Forms
        [WallCreateContentFormFooter::class, WallCreateContentFormFooter::EVENT_AFTER_RUN, [Events::class, 'onPostFormFooterRun']],
        [CommentForm::class, CommentForm::EVENT_AFTER_RUN, [Events::class, 'onCommentFormRun']],
        // Replace the author
        [Post::class, Post::EVENT_AFTER_VALIDATE, [Events::class, 'onAfterValidate']],
        [Post::class, Post::EVENT_BEFORE_INSERT, [Events::class, 'onBeforeInsert']],
        [Post::class, Post::EVENT_AFTER_INSERT, [Events::class, 'onAfterInsert']],
        [Post::class, Post::EVENT_BEFORE_UPDATE, [Events::class, 'onBeforeUpdate']],
        [Post::class, Post::EVENT_AFTER_DELETE, [Events::class, 'onAfterDelete']],
        [Content::class, Content::EVENT_BEFORE_INSERT, [Events::class, 'onBeforeContentInsert']],
        [Content::class, Content::EVENT_BEFORE_UPDATE, [Events::class, 'onBeforeContentUpdate']],
        [Comment::class, Comment::EVENT_AFTER_VALIDATE, [Events::class, 'onAfterValidate']],
        [Comment::class, Comment::EVENT_BEFORE_INSERT, [Events::class, 'onBeforeInsert']],
        [Comment::class, Comment::EVENT_AFTER_REFRESH, [Events::class, 'onCommentRefresh']],
        [Comment::class, Comment::EVENT_AFTER_INSERT, [Events::class, 'onAfterInsert']],
        [Comment::class, Comment::EVENT_BEFORE_UPDATE, [Events::class, 'onBeforeUpdate']],
        [Comment::class, Comment::EVENT_AFTER_DELETE, [Events::class, 'onAfterDelete']],
        [Queue::class, Queue::EVENT_BEFORE_PUSH, [Events::class, 'onBeforeQueuePush']],
        [Application::class, Application::EVENT_AFTER_REQUEST, [Events::class, 'onAfterRequest']],
        // Let authors manage their own anonymous entries
        [WallEntryControls::class, WallEntryControls::EVENT_INIT, [Events::class, 'onWallEntryControlsInit']],
        [CommentControls::class, CommentControls::EVENT_INIT, [Events::class, 'onCommentControlsInit']],
        [ContentController::class, ContentController::EVENT_BEFORE_ACTION, [Events::class, 'onBeforeContentAction']],
        [FileController::class, FileController::EVENT_BEFORE_ACTION, [Events::class, 'onBeforeFileAction']],
        // Protect the account which holds the anonymous entries
        [User::class, User::EVENT_BEFORE_SOFT_DELETE, [Events::class, 'onBeforeUserSoftDelete']],
    ],
];
