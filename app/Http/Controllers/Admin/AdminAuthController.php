<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class AdminAuthController extends Controller
{
    /**
     * 管理者ログイン画面を表示する。
     *
     * @return View
     */
    public function create(): View
    {
        return view('admin.admin-login');
    }

    /**
     * 管理者のログイン認証を実行する。
     *
     * @param Request $request
     * @return RedirectResponse
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(
            [
                'email' => ['required'],
                'password' => ['required'],
            ],
            [
                'email.required' => 'メールアドレスを入力してください',
                'password.required' => 'パスワードを入力してください',
            ]
        );

        if (!Auth::attempt($credentials)) {
            return back()
                ->withErrors([
                    'email' => 'ログイン情報が登録されていません',
                ])
                ->onlyInput('email');
        }

        if (Auth::user()->role !== 1) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors([
                    'email' => 'ログイン情報が登録されていません',
                ])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect('/admin/attendance/list');
    }
}