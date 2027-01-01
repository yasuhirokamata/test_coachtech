# coachtech 勤怠管理アプリ

一般ユーザーが出勤・休憩・退勤を記録し、勤怠一覧の確認や勤怠修正申請を行えるWebアプリケーションです。一般ユーザーの新規会員登録時にはメール認証を行い、認証メールの再送にも対応しています。また、直近6ヶ月の勤怠統計を確認できるマイ勤怠レポート機能を備えています。

管理者はスタッフの勤怠確認、勤怠情報の修正、修正申請の承認に加え、スタッフ別の月次勤怠データをCSV形式で出力できます。

さらに、外部アプリケーションから勤怠データの取得・登録・更新・削除を行える公開APIを提供しています。書き込み系APIにはLaravel Sanctumによる認証を適用しています。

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

#### Viteの設定について

マイ勤怠レポート機能では、以下のCSSファイルを使用します。

`resources/css/reports/index.css`

このファイルは `vite.config.js` の `input` 配列に登録しています。

```javascript
'resources/css/reports/index.css',
```

環境構築時には、`vite.config.js` に上記の設定が含まれていることを確認してください。

設定後、以下のコマンドでフロントエンドをビルドします。

```bash
./vendor/bin/sail npm run build
```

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

※ 一般ユーザーのメール認証機能を実装しています。新規会員登録時にはメール認証が必要です。
初期シーディングで作成される評価用ユーザー3名は、メール認証済みとして登録されます。
管理者はメール認証の対象外です。

## 応用機能

### メール認証

一般ユーザーの新規会員登録時に、メール認証を行います。

- 新規会員登録後、登録したメールアドレス宛に認証メールを送信します。
- メール認証が完了していない一般ユーザーは、勤怠管理画面にアクセスできません。
- 未認証ユーザーにはメール認証誘導画面を表示します。
- 認証メールの再送に対応しています。
- 開発環境ではMailpitで認証メールを確認できます。
- 管理者ユーザーはメール認証の対象外です。

### スタッフ別CSV出力

管理者は、スタッフごとの月次勤怠一覧をCSV形式でダウンロードできます。

- 管理者のスタッフ別月次勤怠一覧画面から出力できます。
- 表示対象のスタッフと年月に対応する勤怠データを出力します。
- 一般ユーザーはCSV出力機能を利用できません。

### マイ勤怠レポート

一般ユーザーは、直近6ヶ月（当月を含む）の勤怠統計を確認できます。

アクセスパス：`/attendance/report`

表示内容：

- **基本サマリー**
  - 総労働時間
  - 総残業時間（1日8時間を超えた分）
  - 平均労働時間（1日あたり）
- **月次推移**
  - 月別労働時間
  - 月別残業時間
- **異常検知**
  - 遅刻回数（9:00を超えて出勤した回数）
  - 早退回数（18:00より前に退勤した回数）
  - 長時間労働回数（1日の労働時間が10時間を超えた日数）

未認証ユーザーはログイン画面へリダイレクトされます。

### 公開API

外部アプリケーションから勤怠情報を取得・登録・更新・削除できるJSON APIを提供しています。

APIのベースパス：`/api/v1`

| HTTPメソッド | エンドポイント | 認証 |
|---|---|---|
| GET | `/attendance-records` | 不要 |
| GET | `/attendance-records/{attendanceRecord}` | 不要 |
| POST | `/attendance-records` | Sanctum認証 |
| PUT/PATCH | `/attendance-records/{attendanceRecord}` | Sanctum認証 |
| DELETE | `/attendance-records/{attendanceRecord}` | Sanctum認証 |

**認証・認可**

- 書き込み系APIにはLaravel Sanctumを使用します。
- BearerトークンをAuthorizationヘッダーに設定します。
- 更新・削除は、勤怠の本人または管理者のみ実行できます。
- 未認証時は401、権限がない場合は403を返します。

**APIの主な機能**

- 勤怠一覧のユーザーID・日付・年月による絞り込み
- ページネーション（デフォルト20件、最大100件）
- 勤怠詳細のユーザー・休憩・修正申請情報の取得
- 勤怠登録・更新時のバリデーション
- JSON形式のエラーレスポンス

## テスト

PHPUnitを使用して、一般ユーザー機能・管理者機能・応用機能のFeatureテストを実装しています。

テスト設定は `phpunit.xml` でSQLiteインメモリDBを指定しています。

### 全テストの実行

```bash
./vendor/bin/sail php vendor/bin/phpunit --do-not-cache-result
```

### 公開APIのFeatureテスト

```bash
./vendor/bin/sail php vendor/bin/phpunit --do-not-cache-result tests/Feature/AttendanceRecordApiTest.php
```

`--do-not-cache-result`は、PHPUnitの結果キャッシュへの書き込みを行わないためのオプションです。

### 直近のテスト結果

PHP 8.2環境で確認した結果：

| テスト対象 | テスト数 | アサーション数 |
|---|---:|---:|
| 公開API | 36件 | 114件 |
| アプリケーション全体 | 122件 | 387件 |

すべてのテストが成功しています。
