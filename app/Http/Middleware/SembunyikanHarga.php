<?php

namespace App\Http\Middleware;

use App\Services\HargaTersembunyi;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class SembunyikanHarga
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse && $request->user() && Gate::forUser($request->user())->denies('lihatHarga')) {
            $response->setData(HargaTersembunyi::dariData($response->getData(false)));
        }

        return $response;
    }
}
