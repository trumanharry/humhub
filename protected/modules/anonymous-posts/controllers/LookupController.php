<?php

namespace humhub\modules\anonymousPosts\controllers;

use humhub\components\access\ControllerAccess;
use humhub\components\Controller;
use humhub\modules\anonymousPosts\models\LookupForm;
use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\comment\models\Comment;
use humhub\modules\post\models\Post;
use Yii;
use yii\web\NotFoundHttpException;

class LookupController extends Controller
{
    /**
     * @inheritdoc
     */
    protected function getAccessRules()
    {
        return [
            [ControllerAccess::RULE_ADMIN_ONLY],
            [ControllerAccess::RULE_DENY_IMPERSONATED],
        ];
    }

    public function actionIndex(string $type, int $id)
    {
        $entry = match ($type) {
            'post' => Post::findOne(['post.id' => $id]),
            'comment' => Comment::findOne(['id' => $id]),
            default => null,
        };

        if (!AnonymityService::canLookup($entry)) {
            throw new NotFoundHttpException();
        }

        $model = new LookupForm(['entry' => $entry]);

        if ($model->load(Yii::$app->request->post()) && $model->validate()) {
            return $this->renderAjax('result', ['author' => $model->lookup(Yii::$app->user->getIdentity())]);
        }

        return $this->renderAjax('index', ['model' => $model]);
    }
}
