# coachtech 勤怠管理アプリ

一般ユーザーが出勤・休憩・退勤を記録し、勤怠一覧の確認や勤怠修正申請を行えるWebアプリケーションです。管理者はスタッフの勤怠確認、勤怠情報の修正、修正申請の承認を行えます。

## 環境構築

以下は **Windows + WSL2（Ubuntu）とDocker Desktop** を想定した初回セットアップ手順です。コマンドはプロジェクトのルートディレクトリで実行してください。

### 1. リポジトリのクローン

GitHubから本リポジトリをクローンし、プロジェクトディレクトリに移動します。

```bash
git clone https://github.com/yasuhirokamata/test_coachtech.git
cd test_coachtech
```

### 2. .envファイルの作成と設定

```bash
cp .env.example .env
```

`.env` の以下の項目を確認・設定してください。

```dotenv
APP_NAME=Laravel
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost

DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password

MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_ENCRYPTION=null
```

Laravel Sailのビルド用に、WSL上でユーザーIDとグループIDを確認します。

```bash
id -u
id -g
```

表示された値を `.env` の `WWWUSER` と `WWWGROUP` に設定してください（例：両方とも `1000` の場合）。

```dotenv
WWWUSER=1000
WWWGROUP=1000
```

`APP_KEY` は次の手順で生成するため、この段階では空欄で構いません。

### 3. Composer依存パッケージのインストール

初回は `vendor/` がないため、Sailコマンドを使用する前にDockerのComposerイメージで依存パッケージをインストールします。

```bash
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/var/www/html" \
  -w /var/www/html \
  laravelsail/php82-composer:latest \
  composer install --ignore-platform-reqs
```

※ `--ignore-platform-reqs` はインストール時のプラットフォーム要件チェックを省略します。インストール後は実際のPHP環境との互換性を確認してください。

### 4. DockerビルドとLaravel Sailの起動

```bash
./vendor/bin/sail build
./vendor/bin/sail up -d
```

`compose.yaml` ではLaravelのPHP 8.2ランタイムを使用します。`mysql`、`phpmyadmin`、`mailpit` も同時に起動します。

起動状況とPHPバージョンは次のコマンドで確認できます。

```bash
docker compose ps
./vendor/bin/sail php -v
```

#### Dockerビルド時の補足

WSL2環境でDockerビルド時に認証情報の取得エラーが発生する場合があります。

今回の検証環境では、Dockerの認証設定を一時的に切り替えることで解消しました。

```bash
mkdir -p ~/.docker-verification
printf '{}\n' > ~/.docker-verification/config.json
DOCKER_CONFIG=$HOME/.docker-verification ./vendor/bin/sail build
```

この方法は公開Dockerイメージを使用する場合の一時的な対処方法です。

通常のDocker認証設定は変更しません。

### 5. アプリケーションキーの生成

```bash
./vendor/bin/sail artisan key:generate
```

### 6. マイグレーションとシーディング

MySQLコンテナの起動完了を確認してから実行してください。

```bash
./vendor/bin/sail artisan migrate --seed
```

この処理でデータベースのテーブルを作成し、`DatabaseSeeder.php` に定義された一般ユーザー・管理者・勤怠・休憩・修正申請のダミーデータを投入します。

**注意：** 既存データを保持するため、通常の環境構築では `migrate:fresh` や `docker compose down -v` は使用しません。また、同じDBでシーディングを繰り返すとメールアドレスの重複などが発生する可能性があります。

### 7. フロントエンドの準備・ビルド

```bash
./vendor/bin/sail npm install
./vendor/bin/sail npm run build
```

CSS・JavaScriptをビルドし、画面表示に必要なファイルを生成します。

ビルドが完了したら、ブラウザからアプリケーションにアクセスしてください。

### 8. アプリケーションへのアクセス

ブラウザで下記の「URL」を参照してください。

## 使用技術（実行環境）

- PHP 8.2.37
- Laravel 10.50.4
- MySQL 8.4
- Docker / Docker Compose
- Laravel Sail（PHP 8.2ランタイム）
- Laravel Fortify（認証）
- Laravel Sanctum
- phpMyAdmin
- Mailpit
- Vite
- PHPUnit 10系

## ER図

![勤怠管理アプリのER図](er-diagram.png)

主なテーブルは `users`、`attendances`、`breaks`、`attendance_requests`、`attendance_request_breaks` です。

## URL

- 開発環境：[http://localhost](http://localhost)
- 一般ユーザーログイン：[http://localhost/login](http://localhost/login)
- 管理者ログイン：[http://localhost/admin/login](http://localhost/admin/login)
- phpMyAdmin：[http://localhost:8080](http://localhost:8080)
- Mailpit：[http://localhost:8025](http://localhost:8025)

※ ポートは `compose.yaml` の環境変数で変更可能です。上記はデフォルト設定でのアクセス先です。

## ログイン情報

初回シーディングで作成される**開発・評価用**アカウントです。本番環境では使用しないでください。

| 区分 | メールアドレス | パスワード |
| --- | --- | --- |
| 一般ユーザー1 | `user1@example.com` | `password` |
| 一般ユーザー2 | `user2@example.com` | `password` |
| 管理者ユーザー | `user3@example.com` | `password` |

管理者の判定には `users.role` を使用し、一般ユーザーは `0`、管理者は `1` として登録しています。

※ メール認証は応用要件として扱い、現時点ではシーディング時に認証済み日時を設定していません。

## Featureテスト

テスト設定は `phpunit.xml` でSQLiteインメモリDBを指定しています。実行前にテストDBの設定を確認してください。

```bash
./vendor/bin/sail artisan test --testsuite=Feature
```

PHP 8.2環境での直近の確認結果：**61 tests passed（202 assertions）**。

---
