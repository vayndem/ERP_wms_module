<?php

namespace App\Exceptions;

use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DokumenTerkunci extends HttpException
{
    public function __construct(string $pesan)
    {
        parent::__construct(422, $pesan);
    }

    public static function jika(bool $terkunci, string $pesan): void
    {
        if ($terkunci) {
            throw new self($pesan);
        }
    }

    public function render(Request $request)
    {
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => false, 'message' => $this->getMessage()], 422);
        }

        return back()->withErrors(['dokumen' => $this->getMessage()]);
    }
}
