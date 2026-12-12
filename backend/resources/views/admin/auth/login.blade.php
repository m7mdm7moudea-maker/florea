@extends('admin.auth.layout')
@section('title', 'دخول اللوحة')
@section('form')
    <h1>دخول لوحة التحكم</h1>
    <form method="post" action="/admin/login" data-bloom>
      @csrf
      <input type="hidden" name="next" value="{{ $next }}">
      <div class="field">
        <label for="email">الإيميل</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" dir="ltr" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email')<p class="field-error" id="email-error" role="alert">{{ $message }}</p>@enderror
      </div>
      <div class="field">
        <label for="password">الباسوورد</label>
        <div class="pass" dir="ltr">
          <input type="password" id="password" name="password" required autocomplete="current-password" dir="ltr" @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
          <button type="button" data-show="password" aria-pressed="false" hidden>إظهار</button>
        </div>
        @error('password')<p class="field-error" id="password-error" role="alert">{{ $message }}</p>@enderror
      </div>
      <label class="remember"><input type="checkbox" name="remember" value="1"> افتكرني على الجهاز ده</label>
      <button class="btn btn--primary btn--block" type="submit">دخول</button>
    </form>
@endsection
