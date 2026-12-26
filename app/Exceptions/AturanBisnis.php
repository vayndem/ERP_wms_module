<?php

namespace App\Exceptions;

use DomainException;
use Illuminate\Http\Request;

class AturanBisnis extends DomainException
{
    public function report(): void {}

    public function render(Request $request)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $this->getMessage()], 422);
        }

        return back()
            ->withInput($request->except('password', 'password_confirmation', 'current_password', 'password_lama'))
            ->withErrors(['dokumen' => $this->getMessage()]);
    }
}
