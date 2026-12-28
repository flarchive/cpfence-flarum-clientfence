<?php

use ClientFence\Flarum\Members;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;

return [
    'up' => function (Builder $schema) {
        $schema->create('clientfence_groups', function (Blueprint $table) {
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('group_id');
            $keys = ['user_id', 'group_id'];
            $table->primary($keys);
            $table->foreign($keys)->references($keys)->on('group_user')->cascadeOnDelete();
        });
    },
    'down' => function (Builder $schema) {
        $db = $schema->getConnection();
        Members::clear($db);
        $schema->drop('clientfence_groups');
        $db->table('settings')->where('key', 'fof-oauth.clientfence.connection')->delete();
        $db->table('group_permission')->where('permission', 'clientfence.viewServices')->delete();
    },
];
