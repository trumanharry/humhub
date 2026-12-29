<?php

namespace humhub\modules\anonymousPosts\controllers;

use humhub\components\access\ControllerAccess;
use humhub\modules\admin\components\Controller;
use humhub\modules\anonymousPosts\models\Lookup;
use humhub\modules\anonymousPosts\services\AnonymityService;
use yii\data\ActiveDataProvider;

class AdminController extends Controller
{
    /**
     * @inheritdoc
     */
    protected function getAccessRules()
    {
        return [
            [ControllerAccess::RULE_ADMIN_ONLY],
        ];
    }

    public function actionIndex()
    {
        return $this->render('index', [
            'isSupportedByStream' => AnonymityService::isSupportedByStream(),
            'dataProvider' => new ActiveDataProvider([
                'query' => Lookup::find()->orderBy(['id' => SORT_DESC]),
                'pagination' => ['pageSize' => 20],
                'sort' => false,
            ]),
        ]);
    }
}
