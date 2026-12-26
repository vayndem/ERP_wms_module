<?php

namespace Tests;

use App\Models\Gudang;
use App\Models\PembagianGudang;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    public function be(UserContract $user, $guard = null)
    {
        $this->app['session']->forget('password_hash_' . ($guard ?? config('auth.defaults.guard')));

        return parent::be($user, $guard);
    }

    protected function petugasGudang(array $atribut = []): User
    {
        return $this->tugaskanSemuaGudang(User::factory()->create(['type' => User::ROLE_WAREHOUSE] + $atribut));
    }

    protected function tugaskanSemuaGudang(User $user): User
    {
        foreach (Gudang::pluck('id') as $gudangId) {
            PembagianGudang::updateOrCreate(
                ['user_id' => $user->id, 'gudang_id' => $gudangId],
                ['boleh_menerima' => true, 'boleh_npk' => true, 'boleh_transfer' => true, 'boleh_opname' => true]
            );
        }

        return $user;
    }
}
