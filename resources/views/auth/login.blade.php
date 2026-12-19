<h1>ログイン画面</h1>

<form method="POST" action="/login">
    @csrf

    <div>
        <label>メールアドレス</label>

        <input
            type="email"
            name="email"
            value="{{ old('email') }}"
        >

        @error('email')
            <p>{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label>パスワード</label>

        <input
            type="password"
            name="password"
        >

        @error('password')
            <p>{{ $message }}</p>
        @enderror
    </div>

    <button type="submit">
        ログイン
    </button>
</form>