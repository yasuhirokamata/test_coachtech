<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminAuthController extends Controller
{
    public function create()
    {
        return view('admin.admin-login');
    }

    public function store(Request $request)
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