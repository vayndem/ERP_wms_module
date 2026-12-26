<?php

namespace App\Policies;

use App\Models\ReturPenjualan;
use App\Models\User;

class ReturPenjualanPolicy
{
    public function isiNotaRetur(User $user, ReturPenjualan $retur): bool
    {
        return $user->isAccounting();
    }
}
