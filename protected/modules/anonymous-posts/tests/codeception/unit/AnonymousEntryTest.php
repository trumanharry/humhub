<?php

namespace anonymousPosts\unit;

use humhub\modules\activity\models\Activity;
use humhub\modules\anonymousPosts\models\AnonymousAuthor;
use humhub\modules\anonymousPosts\models\Lookup;
use humhub\modules\anonymousPosts\models\LookupForm;
use humhub\modules\anonymousPosts\Module;
use humhub\modules\anonymousPosts\services\AnonymityService;
use humhub\modules\comment\models\Comment;
use humhub\modules\comment\notifications\NewComment;
use humhub\modules\content\models\Content;
use humhub\modules\content\notifications\ContentCreated;
use humhub\modules\content\widgets\stream\StreamEntryWidget;
use humhub\modules\file\models\File;
use humhub\modules\live\models\Live;
use humhub\modules\notification\models\Notification;
use humhub\modules\post\models\Post;
use humhub\modules\space\models\Space;
use humhub\modules\user\components\Impersonation;
use humhub\modules\user\models\User;
use humhub\modules\user\notifications\Mentioned;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;
use yii\web\ForbiddenHttpException;

/**
 * User1 (id 2) is a member of space 3, User2 (id 3) its moderator and Admin (id 1) its administrator
 */
class AnonymousEntryTest extends HumHubDbTestCase
{
    private Space $space;

    protected function setUp(): void
    {
        parent::setUp();

        AnonymousAuthor::deleteAll();
        Lookup::deleteAll();

        $this->space = Space::findOne(['id' => 3]);
        $this->space->moduleManager->enable('anonymous-posts');
        $this->tick();
    }

    protected function tearDown(): void
    {
        $this->tick(false);
        parent::tearDown();
    }

    private function tick(bool $checked = true): void
    {
        Yii::$app->request->setBodyParams($checked ? [AnonymityService::PARAM => '1'] : []);
    }

    private function createPost(string $message = 'Secret post', array $attributes = []): Post
    {
        $post = new Post($this->space, Content::VISIBILITY_PUBLIC, ['message' => $message] + $attributes);
        $this->assertTrue($post->save(), print_r($post->getErrors(), true));

        return Post::findOne(['post.id' => $post->id]);
    }

    private function createComment(Post $post, string $message = 'Secret comment', ?int $parentId = null): Comment
    {
        $comment = new Comment(['message' => $message]);
        $comment->content_id = $post->content->id;
        $comment->parent_comment_id = $parentId;
        $this->assertTrue($comment->save(), print_r($comment->getErrors(), true));

        return Comment::findOne(['id' => $comment->id]);
    }

    /**
     * Counts the rows which refer to the user, for each user column in the database.
     * A new place where core stores an author makes the test below fail.
     */
    private function countRowsOf(int $userId): array
    {
        $counts = [];
        foreach (Yii::$app->db->schema->getTableSchemas() as $table) {
            foreach ($table->columns as $column) {
                if (preg_match('/^(created_by|updated_by|user_id|originator_user_id|admin_id|.*_user_id)$/', $column->name)) {
                    $counts[$table->name . '.' . $column->name] = (int)(new \yii\db\Query())
                        ->from($table->name)->where([$column->name => $userId])->count();
                }
            }
        }

        return $counts;
    }

    public function testNoTableNamesTheAuthorExceptTheKnownOnes()
    {
        $this->becomeUser('User1');
        $this->createPost('warm up');
        $before = $this->countRowsOf(2);

        $post = $this->createPost();
        $comment = $this->createComment($post);
        $this->createComment($post, 'Secret reply', $comment->id);
        $post->message = 'Changed';
        $this->assertNotFalse($post->save());

        $changed = array_keys(array_diff_assoc($this->countRowsOf(2), $before));
        sort($changed);

        // user_follow: authors get notified about answers. It lists everybody who ever took part.
        $this->assertSame(['anonymous_posts_author.user_id', 'user_follow.user_id'], $changed);
    }

    public function testEntriesBelongToTheAnonymousUser()
    {
        $anonymous = AnonymityService::getAnonymousUser();
        $this->becomeUser('User1');
        $post = $this->createPost();
        $comment = $this->createComment($post);

        foreach ([$post->content, $comment] as $record) {
            $this->assertSame($anonymous->id, $record->created_by);
            $this->assertSame($anonymous->id, $record->updated_by);
        }
        $this->assertSame(2, AnonymityService::getAuthorLink($post)->user_id);
        $this->assertSame(2, AnonymityService::getAuthorLink($comment)->user_id);

        $this->becomeUser('User2');
        $html = StreamEntryWidget::renderStreamEntry($post);
        $this->assertStringContainsString('Secret comment', $html);
        $this->assertStringNotContainsString('Peter', $html);
        $this->assertStringNotContainsString(User::findOne(2)->guid, $html);
    }

    public function testNotificationsActivitiesAndLiveEventsAreAnonymous()
    {
        $anonymous = AnonymityService::getAnonymousUser();
        $user1 = User::findOne(['id' => 2]);
        $this->becomeUser('User2');
        $this->tick(false);
        $target = $this->createPost('Named post');

        $this->tick();
        $this->becomeUser('User1');
        $mention = '[Sara](mention:' . User::findOne(['id' => 3])->guid . ' "/u/user2")';
        $post = $this->createPost('Hello ' . $mention);
        $comment = $this->createComment($target);

        $this->assertHasNotification(Mentioned::class, $post, $anonymous->id, 3);
        $this->assertHasNotification(NewComment::class, $comment, $anonymous->id, 3);
        $this->assertSame(0, (int)Notification::find()->where(['originator_user_id' => 2, 'source_pk' => $post->id, 'source_class' => Post::class])->count());
        $this->assertSame(0, (int)Notification::find()->where(['originator_user_id' => 2, 'source_pk' => $comment->id, 'source_class' => Comment::class])->count());

        $activities = Activity::find()->where(['activity.content_id' => $post->content->id])->all();
        $this->assertNotEmpty($activities);
        foreach ($activities as $activity) {
            $this->assertSame($anonymous->id, (int)$activity->created_by);
        }

        foreach (Live::find()->all() as $live) {
            $this->assertStringNotContainsString($user1->guid, $live->serialized_data);
        }
    }

    public function testAuthorIsNotifiedAboutAnswersButNotAboutOwnEntries()
    {
        $this->becomeUser('User1');
        $post = $this->createPost();
        $ownComment = $this->createComment($post);
        $this->assertHasNoNotification(ContentCreated::class, $post, null, 2);
        $this->assertHasNoNotification(NewComment::class, $ownComment, null, 2);

        $this->tick(false);
        $this->becomeUser('User2');
        $answer = $this->createComment($post, 'Answer');
        $this->assertSame(3, $answer->created_by);
        $this->assertHasNotification(NewComment::class, $answer, 3, 2);
    }

    public function testUntickedEntriesKeepTheirAuthor()
    {
        $this->tick(false);
        $this->becomeUser('User1');
        $post = $this->createPost();
        $this->assertSame(2, $post->content->created_by);
        $this->assertSame(2, $this->createComment($post)->created_by);
        $this->assertNull(AnonymityService::getAuthorLink($post));
    }

    public function testAlwaysAnonymousSpace()
    {
        $this->tick(false);
        Yii::$app->getModule('anonymous-posts')->settings->contentContainer($this->space)->set(Module::SETTING_ALWAYS, 1);
        $this->becomeUser('User1');
        $post = $this->createPost();
        $this->assertSame(AnonymityService::getAnonymousUser()->id, $post->content->created_by);
        $this->assertSame(AnonymityService::getAnonymousUser()->id, $this->createComment($post)->created_by);
    }

    public function testNothingIsSavedWhereAnonymityIsNotAvailable()
    {
        $this->becomeUser('User1');
        $this->space->moduleManager->disable('anonymous-posts');
        $this->space = Space::findOne(['id' => 3]);

        $post = new Post($this->space, ['message' => 'Not here']);
        $this->assertFalse($post->save());
        $this->assertArrayHasKey('message', $post->getErrors());

        $this->expectException(ForbiddenHttpException::class);
        (new Post($this->space, ['message' => 'Not here']))->save(false);
    }

    public function testDraftsAreRefused()
    {
        $this->becomeUser('User1');
        $post = new Post($this->space, ['message' => 'Draft']);
        $post->content->getStateService()->set(Content::STATE_DRAFT);
        $this->assertFalse($post->save());
    }

    public function testEditingStaysAnonymous()
    {
        $anonymousId = AnonymityService::getAnonymousUser()->id;
        $this->becomeUser('User1');
        $post = $this->createPost();
        $comment = $this->createComment($post);

        $this->tick(false);
        $post->message = 'Changed [Sara](mention:' . User::findOne(['id' => 3])->guid . ' "/u/user2")';
        $this->assertNotFalse($post->save());
        $comment->message = 'Changed';
        $this->assertTrue($comment->save());

        $this->assertSame($anonymousId, Post::findOne(['post.id' => $post->id])->content->updated_by);
        $this->assertSame($anonymousId, Comment::findOne(['id' => $comment->id])->updated_by);
        $this->assertHasNotification(Mentioned::class, $post, $anonymousId, 3);

        // Others are not hidden when they moderate the entry
        $this->becomeUser('Admin');
        $post = Post::findOne(['post.id' => $post->id]);
        $post->message = 'Moderated';
        $post->save();
        $this->assertSame(1, Post::findOne(['post.id' => $post->id])->content->updated_by);
    }

    public function testFilesDoNotNameTheUploader()
    {
        $this->becomeUser('User1');
        $file = new File(['file_name' => 'a.txt', 'mime_type' => 'text/plain', 'size' => 1]);
        $file->save(false);
        $this->assertSame(2, (int)$file->created_by);

        $post = $this->createPost();
        $post->fileManager->attach($file->guid);
        AnonymityService::maskFiles();
        $file = File::findOne($file->id);
        $this->assertSame(AnonymityService::getAnonymousUser()->id, (int)$file->created_by);
        $this->assertNotSame(2, (int)$file->updated_by);
    }

    public function testOnlyTheAuthorManagesTheEntry()
    {
        $this->becomeUser('User1');
        $post = $this->createPost();
        $this->assertFalse($post->content->canEdit());
        $this->assertTrue(AnonymityService::canManageOwn($post));

        $this->becomeUser('User2');
        $this->assertFalse(AnonymityService::canManageOwn($post));
        $this->assertFalse(AnonymityService::canLookup($post));
    }

    public function testImpersonationDoesNotRevealTheAuthor()
    {
        $this->becomeUser('User1');
        $post = $this->createPost();

        Yii::$app->session->set(Impersonation::SESSION_KEY, ['id' => 1]);
        try {
            $this->assertTrue(Yii::$app->user->impersonation->isActive());
            $this->assertFalse(AnonymityService::canManageOwn($post));
            $this->assertFalse((new Post($this->space, ['message' => 'As User1']))->save());
        } finally {
            Yii::$app->session->remove(Impersonation::SESSION_KEY);
        }
    }

    public function testLookupIsLogged()
    {
        $this->becomeUser('User1');
        $post = $this->createPost();

        $this->becomeUser('Admin');
        $this->assertTrue(AnonymityService::canLookup($post));

        $form = new LookupForm(['entry' => $post]);
        $this->assertFalse($form->validate(), 'A reason is required');
        $this->assertSame(0, (int)Lookup::find()->count());

        $form->reason = 'Harassment report';
        $this->assertTrue($form->validate());
        $this->assertSame(2, $form->lookup(Yii::$app->user->getIdentity())->id);

        $log = Lookup::find()->one();
        $this->assertSame(1, $log->admin_id);
        $this->assertSame('Harassment report', $log->reason);
        $this->assertSame($post->id, $log->getEntry()->id);
    }

    public function testDeletedEntriesForgetTheirAuthor()
    {
        $this->becomeUser('User1');
        $post = $this->createPost();
        $this->createComment($post);
        $this->assertSame(2, (int)AnonymousAuthor::find()->count());
        $post->hardDelete();
        $this->assertSame(0, (int)AnonymousAuthor::find()->count());
    }

    public function testStaleLinkIsReplaced()
    {
        AnonymityService::linkAuthor(Post::class, 999999, 3);
        AnonymityService::linkAuthor(Post::class, 999999, 2);
        $this->assertSame([2], AnonymousAuthor::find()->select('user_id')->where(['object_id' => 999999])->column());
    }

    public function testAuthorIsNotEmailedAboutOwnPrivatePost()
    {
        $this->becomeUser('User1');
        $post = new Post($this->space, Content::VISIBILITY_PRIVATE, ['message' => 'Private']);
        $this->assertTrue($post->save());
        $this->assertHasNoNotification(ContentCreated::class, $post, null, 2);

        // User1 does get notified about the private posts of others
        $this->becomeUser('User2');
        $post = new Post($this->space, Content::VISIBILITY_PRIVATE, ['message' => 'Private']);
        $this->assertTrue($post->save());
        $this->assertHasNotification(ContentCreated::class, $post, AnonymityService::getAnonymousUser()->id, 2);
    }

    public function testAnonymousAccountCannotBeDeleted()
    {
        $this->expectException(ForbiddenHttpException::class);
        AnonymityService::getAnonymousUser()->softDelete();
    }
}
