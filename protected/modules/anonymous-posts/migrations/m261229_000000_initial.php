<?php

use humhub\components\Migration;

class m261229_000000_initial extends Migration
{
    public function safeUp()
    {
        $this->safeCreateTable('anonymous_posts_author', [
            'id' => $this->primaryKey(),
            'object_model' => $this->string(100)->notNull(),
            'object_id' => $this->integer()->notNull(),
            'user_id' => $this->integer()->notNull(),
        ]);
        $this->safeCreateIndex('ux_anonymous_posts_author_object', 'anonymous_posts_author', ['object_model', 'object_id'], true);
        $this->safeAddForeignKey('fk_anonymous_posts_author_user', 'anonymous_posts_author', 'user_id', 'user', 'id', 'CASCADE', 'CASCADE');

        // No foreign keys: a log entry must outlive the administrator and the entry it is about
        $this->safeCreateTable('anonymous_posts_lookup', [
            'id' => $this->primaryKey(),
            'admin_id' => $this->integer()->notNull(),
            'admin_name' => $this->string(255)->notNull(),
            'object_model' => $this->string(100)->notNull(),
            'object_id' => $this->integer()->notNull(),
            'reason' => $this->text()->notNull(),
            'created_at' => $this->dateTime()->notNull(),
        ]);
    }

    public function safeDown()
    {
        $this->safeDropTable('anonymous_posts_lookup');
        $this->safeDropTable('anonymous_posts_author');
    }
}
