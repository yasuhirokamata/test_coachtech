<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGeneralUserEmailVerified
{
    /**
     * 一般ユーザーのみメール認証を必須にする。
     *
     * @param Request $request HTTPリクエスト
     * @param Closure $next 次の処理
     * @return Response HTTPレスポンス
     */
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        if (
            $user &&
            (int) $user->role === 0 &&
            !$user->hasVerifiedEmail()
        ) {
            return redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
