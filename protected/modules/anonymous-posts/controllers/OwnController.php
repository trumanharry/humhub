<?php

namespace humhub\modules\anonymousPosts\controllers;

use humhub\components\access\ControllerAccess;
use humhub\components\Controller;
use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\comment\models\Comment;
use humhub\modules\comment\widgets\Comment as CommentWidget;
use humhub\modules\content\widgets\stream\StreamEntryWidget;
use humhub\modules\content\widgets\stream\WallStreamEntryOptions;
use humhub\modules\file\handler\FileHandlerCollection;
use humhub\modules\file\models\File;
use humhub\modules\post\models\forms\PostEditForm;
use humhub\modules\post\models\Post;
use humhub\modules\post\widgets\Form;
use Yii;
use yii\helpers\Url;
use yii\web\NotFoundHttpException;

/**
 * Lets authors edit and delete their own anonymous entries.
 *
 * The core controllers cannot do this, since they compare `created_by` with the current user.
 */
class OwnController extends Controller
{
    /**
     * @inheritdoc
     */
    protected function getAccessRules()
    {
        return [
            [ControllerAccess::RULE_LOGGED_IN_ONLY],
            [ControllerAccess::RULE_POST => ['delete-post', 'delete-comment', 'delete-file']],
        ];
    }

    public function actionEditPost(int $id)
    {
        $post = $this->ensureOwn(Post::findOne(['post.id' => $id]));
        $model = new PostEditForm(['post' => $post]);

        if ($model->load(Yii::$app->request->post())) {
            if ($model->save()) {
                return $this->renderAjaxContent(StreamEntryWidget::renderStreamEntry(
                    Post::findOne(['post.id' => $id]),
                    WallStreamEntryOptions::getInstanceFromRequest(),
                ));
            }
            Yii::$app->response->statusCode = 400;
        }

        return $this->renderAjax('@post/views/post/edit', [
            'model' => $model,
            'fileHandlers' => $this->getFileHandlers(),
            'submitUrl' => Url::to(['/anonymous-posts/own/edit-post', 'id' => $id]),
            'viewContext' => Yii::$app->request->get('viewContext'),
            'mentioningUrl' => Form::getSpaceMentioningUrl($post->content->container),
        ]);
    }

    public function actionEditComment(int $id)
    {
        $comment = $this->ensureOwn(Comment::findOne(['id' => $id]));

        if ($comment->load(Yii::$app->request->post())) {
            if ($comment->save()) {
                return $this->renderAjaxContent(CommentWidget::widget(['comment' => $comment, 'justEdited' => true]));
            }
            Yii::$app->response->statusCode = 400;
        }

        return $this->renderAjax('@comment/views/comment/edit', [
            'comment' => $comment,
            'submitUrl' => Url::to(['/anonymous-posts/own/edit-comment', 'id' => $id]),
            'fileHandlers' => $this->getFileHandlers(),
        ]);
    }

    public function actionDeletePost(int $id)
    {
        $post = $this->ensureOwn(Post::findOne(['post.id' => $id]));

        return $this->asJson([
            'success' => $post->content->softDelete(),
            'uniqueId' => $post->content->getUniqueId(),
            'pk' => $post->content->id,
        ]);
    }

    public function actionDeleteComment(int $id)
    {
        return $this->asJson(['success' => (bool)$this->ensureOwn(Comment::findOne(['id' => $id]))->delete()]);
    }

    public function actionDeleteFile(string $guid)
    {
        $file = File::findOne(['guid' => $guid]);
        $record = $file?->getPolymorphicRelation();
        $this->ensureOwn($record instanceof Post || $record instanceof Comment ? $record : null);

        return $this->asJson(['success' => (bool)$file->delete()]);
    }

    /**
     * Answers "not found" for entries of others as well, to not tell which entries have a known author
     */
    private function ensureOwn(Post|Comment|null $record): Post|Comment
    {
        if (!AnonymityService::canManageOwn($record)) {
            throw new NotFoundHttpException();
        }

        return $record;
    }

    private function getFileHandlers(): array
    {
        return FileHandlerCollection::getByType([FileHandlerCollection::TYPE_IMPORT, FileHandlerCollection::TYPE_CREATE]);
    }
}
