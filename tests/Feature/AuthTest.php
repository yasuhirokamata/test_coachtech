<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    // ----------------------------------------
    // No.1 一般ユーザー登録
    // ----------------------------------------

    // 登録用の共通データ
    private function registrationData(array $changes = []): array
    {
        return array_merge([
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $changes);
    }

    // No.1-1 名前未入力
    public function test_registration_name_required(): void
    {
        $response = $this->post(
            '/register',
            $this->registrationData([
                'name' => '',
            ])
        );

        $response->assertSessionHasErrors([
            'name' => 'お名前を入力してください',
        ]);
    }

    // No.1-2 メールアドレス未入力
    public function test_registration_email_required(): void
    {
        $response = $this->post(
            '/register',
            $this->registrationData([
                'email' => '',
            ])
        );

        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);
    }

    // No.1-3 メール形式不正
    public function test_registration_invalid_email(): void
    {
        $response = $this->post(
            '/register',
            $this->registrationData([
                'email' => 'invalid-email',
            ])
        );

        $response->assertSessionHasErrors([
            'email' => 'メールアドレスはメール形式で入力してください',
        ]);
    }

    // No.1-4 パスワード未入力
    public function test_registration_password_required(): void
    {
        $response = $this->post(
            '/register',
            $this->registrationData([
                'password' => '',
                'password_confirmation' => '',
            ])
        );

        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);
    }

    // No.1-5 パスワード8文字未満
    public function test_registration_password_too_short(): void
    {
        $response = $this->post(
            '/register',
            $this->registrationData([
                'password' => 'abc123',
                'password_confirmation' => 'abc123',
            ])
        );

        $response->assertSessionHasErrors('password');
    }

    // No.1-6 パスワード確認不一致
    public function test_registration_password_confirmation(): void
    {
        $response = $this->post(
            '/register',
            $this->registrationData([
                'password_confirmation' => 'different123',
            ])
        );

        $response->assertSessionHasErrors([
            'password' => 'パスワードと一致しません',
        ]);
    }

    // No.1-7 正常登録
    public function test_registration_success(): void
    {
        $response = $this->post(
            '/register',
            $this->registrationData()
        );

        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'name' => 'テストユーザー',
            'email' => 'test@example.com',
            'role' => 0,
        ]);

        $user = User::where(
            'email',
            'test@example.com'
        )->firstOrFail();

        $this->assertAuthenticatedAs($user);
    }


    // ----------------------------------------
    // No.2 一般ユーザーログイン
    // ----------------------------------------

    // ログイン用の共通データ
    private function loginData(array $changes = []): array
    {
        return array_merge([
            'email' => 'user@example.com',
            'password' => 'password123',
        ], $changes);
    }

    // No.2-1 メールアドレス未入力
    public function test_user_login_email_required(): void
    {
        $this->post(
            '/login',
            $this->loginData([
                'email' => '',
            ])
        )->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    // No.2-2 パスワード未入力
    public function test_user_login_password_required(): void
    {
        $this->post(
            '/login',
            $this->loginData([
                'password' => '',
            ])
        )->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    // No.2-3 ログイン情報が不正
    public function test_user_login_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => 'password123',
            'role' => 0,
        ]);

        $this->post(
            '/login',
            $this->loginData([
                'password' => 'wrongpassword',
            ])
        )->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    // No.2-4 正常ログイン
    public function test_user_login_success(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => 'password123',
            'role' => 0,
        ]);

        $response = $this->post(
            '/login',
            $this->loginData()
        );

        $response->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user);
    }


    // ----------------------------------------
    // No.3 管理者ログイン
    // ----------------------------------------

    // 管理者ログイン用の共通データ
    private function adminLoginData(array $changes = []): array
    {
        return array_merge([
            'email' => 'admin@example.com',
            'password' => 'password123',
        ], $changes);
    }

    // No.3-1 メールアドレス未入力
    public function test_admin_login_email_required(): void
    {
        $response = $this->post(
            '/admin/login',
            $this->adminLoginData([
                'email' => '',
            ])
        );

        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);

        $this->assertGuest();
    }

    // No.3-2 パスワード未入力
    public function test_admin_login_password_required(): void
    {
        $response = $this->post(
            '/admin/login',
            $this->adminLoginData([
                'password' => '',
            ])
        );

        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);

        $this->assertGuest();
    }

    // No.3-3 ログイン情報が不正
    public function test_admin_login_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => 1,
        ]);

        $response = $this->post(
            '/admin/login',
            $this->adminLoginData([
                'password' => 'wrongpassword',
            ])
        );

        $response->assertSessionHasErrors([
            'email' => 'ログイン情報が登録されていません',
        ]);

        $this->assertGuest();
    }

    // No.3-4 一般ユーザーは管理者ログインできない
    public function test_normal_user_cannot_login_as_admin(): void
    {
        User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => 0,
        ]);

        $response = $this->post(
            '/admin/login',
            $this->adminLoginData()
        );

        $response->assertSessionHasErrors([
            'email' => 'ログイン情報が登録されていません',
        ]);

        $this->assertGuest();
    }

    // No.3-5 管理者の正常ログイン
    public function test_admin_login_success(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => 1,
        ]);

        $response = $this->post(
            '/admin/login',
            $this->adminLoginData()
        );

        $response->assertRedirect(
            '/admin/attendance/list'
        );

        $this->assertAuthenticatedAs($admin);
    }
}