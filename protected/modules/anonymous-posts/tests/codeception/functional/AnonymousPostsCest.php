<?php

namespace anonymousPosts\functional;

use anonymousPosts\FunctionalTester;
use humhub\modules\anonymousPosts\models\AnonymousAuthor;
use humhub\modules\anonymousPosts\models\Lookup;
use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\comment\models\Comment;
use humhub\modules\content\models\Content;
use humhub\modules\file\models\File;
use humhub\modules\post\models\Post;
use humhub\modules\space\models\Space;
use PHPUnit\Framework\Assert;
use Yii;

class AnonymousPostsCest
{
    public function _before(): void
    {
        // Functional tests are not rolled back
        AnonymousAuthor::deleteAll();
        Lookup::deleteAll();
    }

    private function enable(): Space
    {
        $space = Space::findOne(['id' => 3]);
        $space->moduleManager->enable('anonymous-posts');

        return $space;
    }

    private function post(FunctionalTester $I, string $route, array $params, array $data): void
    {
        $I->sendAjaxPostRequest(Yii::$app->urlManager->createUrl([$route] + $params), $data);
    }

    private function createPost(FunctionalTester $I, Space $space, array $data = []): Post
    {
        $this->post($I, '/post/post/post', ['cguid' => $space->guid], $data + [
            'Post' => ['message' => 'Secret post'],
            'containerGuid' => $space->guid,
            'state' => Content::STATE_PUBLISHED,
            AnonymityService::PARAM => '1',
        ]);
        $I->seeResponseCodeIs(200);

        return Post::find()->where(['message' => 'Secret post'])->orderBy(['post.id' => SORT_DESC])->one();
    }

    public function testFormsOfferTheCheckboxOnlyWhereEnabled(FunctionalTester $I)
    {
        $space = Space::findOne(['id' => 3]);
        $I->amUser1();
        $I->amOnRoute('/post/post/create-form', ['cguid' => $space->guid]);
        $I->dontSee('Post anonymously');

        $this->enable();
        $I->amOnRoute('/post/post/create-form', ['cguid' => $space->guid]);
        $I->see('Post anonymously');
        $I->see('every lookup is logged');
    }

    public function testCreateWithFileEditAndDelete(FunctionalTester $I)
    {
        $space = $this->enable();
        $anonymousId = AnonymityService::getAnonymousUser()->id;
        $I->amUser1();

        $file = new File(['file_name' => 'a.txt', 'mime_type' => 'text/plain', 'size' => 1]);
        $file->created_by = 2;
        $file->updated_by = 2;
        $file->save(false);

        $post = $this->createPost($I, $space, ['fileList' => [$file->guid]]);
        Assert::assertEquals($anonymousId, $post->content->created_by);
        $file = File::findOne($file->id);
        Assert::assertEquals($post->id, $file->object_id);
        Assert::assertEquals($anonymousId, $file->created_by);
        Assert::assertEquals($anonymousId, $file->updated_by);

        // The core action stays closed, the own one works
        $this->post($I, '/post/post/edit', ['id' => $post->id, 'cguid' => $space->guid], ['Post' => ['message' => 'x']]);
        $I->seeResponseCodeIs(403);
        $this->post($I, '/anonymous-posts/own/edit-post', ['id' => $post->id], ['Post' => ['message' => 'Edited']]);
        $I->seeResponseCodeIs(200);
        $post = Post::findOne(['post.id' => $post->id]);
        Assert::assertEquals('Edited', $post->message);
        Assert::assertEquals($anonymousId, $post->content->updated_by);

        $this->post($I, '/file/file/delete', [], ['guid' => $file->guid]);
        $I->seeResponseCodeIs(200);
        Assert::assertNull(File::findOne($file->id));

        $this->post($I, '/content/content/delete', [], ['id' => $post->content->id]);
        $I->seeResponseCodeIs(200);
        Assert::assertEquals(Content::STATE_DELETED, Content::findOne($post->content->id)->state);
    }

    public function testCommentAndReply(FunctionalTester $I)
    {
        $space = $this->enable();
        $anonymousId = AnonymityService::getAnonymousUser()->id;
        $I->amUser1();
        $post = $this->createPost($I, $space);

        $data = ['Comment' => ['message' => 'Secret comment'], AnonymityService::PARAM => '1'];
        $this->post($I, '/comment/comment/post', [], $data + ['contentId' => $post->content->id]);
        $I->seeResponseCodeIs(200);
        $comment = Comment::findOne(['message' => 'Secret comment']);
        Assert::assertEquals($anonymousId, $comment->created_by);

        $data['Comment']['message'] = 'Secret reply';
        $this->post($I, '/comment/comment/post', [], $data + ['contentId' => $post->content->id, 'parentCommentId' => $comment->id]);
        $reply = Comment::findOne(['message' => 'Secret reply']);
        Assert::assertEquals($comment->id, $reply->parent_comment_id);
        Assert::assertEquals($anonymousId, $reply->created_by);

        $this->post($I, '/anonymous-posts/own/edit-comment', ['id' => $reply->id], ['Comment' => ['message' => 'Edited reply']]);
        $I->seeResponseCodeIs(200);
        Assert::assertEquals('Edited reply', Comment::findOne($reply->id)->message);
        $this->post($I, '/anonymous-posts/own/delete-comment', ['id' => $reply->id], []);
        Assert::assertNull(Comment::findOne($reply->id));
    }

    public function testOthersCannotManageOrLookUp(FunctionalTester $I)
    {
        $space = $this->enable();
        $I->amUser1();
        $post = $this->createPost($I, $space);

        // User2 moderates the space
        $I->switchIdentity('User2');
        foreach (['/anonymous-posts/own/edit-post', '/anonymous-posts/own/delete-post'] as $route) {
            $this->post($I, $route, ['id' => $post->id], ['Post' => ['message' => 'x']]);
            $I->seeResponseCodeIs(404);
        }
        $this->post($I, '/anonymous-posts/lookup/index', ['type' => 'post', 'id' => $post->id], ['LookupForm' => ['reason' => 'x']]);
        $I->seeResponseCodeIs(403);
        $I->amOnRoute('/anonymous-posts/admin/index');
        $I->seeResponseCodeIs(403);
        Assert::assertEquals(0, (int)Lookup::find()->count());
    }

    public function testAdminLookup(FunctionalTester $I)
    {
        $space = $this->enable();
        $I->amUser1();
        $post = $this->createPost($I, $space);
        $name = AnonymousAuthor::findOne(['object_id' => $post->id])->user->displayName;

        $I->switchIdentity('Admin');
        $I->amOnRoute('/anonymous-posts/lookup/index', ['type' => 'post', 'id' => $post->id]);
        $I->see('Reason');
        $I->dontSee($name);
        $this->post($I, '/anonymous-posts/lookup/index', ['type' => 'post', 'id' => $post->id], ['LookupForm' => ['reason' => '']]);
        $I->dontSee($name);
        Assert::assertEquals(0, (int)Lookup::find()->count());

        $this->post($I, '/anonymous-posts/lookup/index', ['type' => 'post', 'id' => $post->id], ['LookupForm' => ['reason' => 'Abuse report']]);
        $I->see($name);
        Assert::assertEquals(1, (int)Lookup::find()->count());

        $I->amOnRoute('/anonymous-posts/admin/index');
        $I->see('Abuse report');
        $I->see('Post #' . $post->id);
        $I->dontSee($name);
    }

    public function testSpaceSetting(FunctionalTester $I)
    {
        $space = $this->enable();
        $I->amUser1();
        $I->amOnRoute('/anonymous-posts/container-config/index', ['cguid' => $space->guid]);
        $I->seeResponseCodeIs(403);

        $I->switchIdentity('Admin');
        $this->post($I, '/anonymous-posts/container-config/index', ['cguid' => $space->guid], ['ContainerSettings' => ['alwaysAnonymous' => '1']]);
        $I->seeResponseCodeIs(200);
        $I->amOnRoute('/post/post/create-form', ['cguid' => $space->guid]);
        $I->see('Everything you write in this space is anonymous');
    }
}
