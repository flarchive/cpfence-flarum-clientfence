<?php

namespace ClientFence\Flarum;

use Flarum\Group\Group;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

final class Groups
{
    public static function available(): Builder
    {
        return Group::whereNotIn('id', [Group::ADMINISTRATOR_ID, Group::GUEST_ID, Group::MEMBER_ID]);
    }

    public static function valid(mixed $ids): bool
    {
        return is_array($ids) && array_is_list($ids) && !array_filter($ids, fn ($id) => !is_int($id));
    }

    public static function sync(User $user, array $wanted): void
    {
        $db = $user->getConnection();
        $db->transaction(function () use ($db, $user, $wanted) {
            $owned = $db->table('clientfence_groups')->where('user_id', $user->id);
            $user->groups()->detach($owned->whereNotIn('group_id', $wanted)->pluck('group_id'));

            $ids = self::available()->whereIn('id', $wanted)->pluck('id');
            $changes = $user->groups()->syncWithoutDetaching($ids);
            $user->unsetRelation('groups');
            $db->table('clientfence_groups')->insert(array_map(
                fn ($id) => ['user_id' => $user->id, 'group_id' => $id],
                $changes['attached']
            ));
        });
    }
}
