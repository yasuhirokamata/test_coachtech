<h1>会員登録画面</h1>

<form method="POST" action="/register">
    @csrf

    <div>
        <label>お名前</label>
        <input type="text" name="name" value="{{ old('name') }}">
        @error('name')
            <p>{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label>メールアドレス</label>
        <input type="email" name="email" value="{{ old('email') }}">
        @error('email')
            <p>{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label>パスワード</label>
        <input type="password" name="password">
        @error('password')
            <p>{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label>確認用パスワード</label>
        <input type="password" name="password_confirmation">
        @error('password')
            <p>{{ $message }}</p>
        @enderror
    </div>

    <button type="submit">
        登録
    </button>
</form>