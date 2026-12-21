<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Contracts\View\View;

class AdminStaffController extends Controller
{
    /**
     * 一般ユーザーのスタッフ一覧を表示する。
     *
     * @return View
     */
    public function index(): View
    {
        $users = User::where('role', 0)->get();

        return view(
            'admin.staff-list',
            compact('users')
        );
    }
}

