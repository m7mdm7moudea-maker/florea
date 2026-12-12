@extends('admin.auth.layout')
@section('title', 'تجهيز أول أدمن')
@section('form')
    <h1>أول أدمن في فلوريا</h1>
    <p class="lede">الصفحة دي بتتقفل لوحدها أول ما الحساب يتعمل.</p>
    <form method="post" action="/admin/setup" data-bloom>
      @csrf
      <input type="hidden" name="token" value="{{ $token }}">
      <div class="field">
        <label for="name">الاسم</label>
        <input type="text" id="name" name="name" value="{{ old('name') }}" required autocomplete="name" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
        @error('name')<p class="field-error" id="name-error" role="alert">{{ $message }}</p>@enderror
      </div>
      <div class="field">
        <label for="email">الإيميل</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="username" dir="ltr" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
        @error('email')<p class="field-error" id="email-error" role="alert">{{ $message }}</p>@enderror
      </div>
      <div class="field">
        <label for="password">الباسوورد</label>
        <div class="pass" dir="ltr">
          <input type="password" id="password" name="password" required minlength="10" autocomplete="new-password" dir="ltr" aria-describedby="password-hint @error('password') password-error @enderror" @error('password') aria-invalid="true" @enderror>
          <button type="button" data-show="password" aria-pressed="false" hidden>إظهار</button>
        </div>
        <p class="hint" id="password-hint">١٠ حروف على الأقل.</p>
        @error('password')<p class="field-error" id="password-error" role="alert">{{ $message }}</p>@enderror
      </div>
      <div class="field">
        <label for="password_confirmation">تأكيد الباسوورد</label>
        <input type="password" id="password_confirmation" name="password_confirmation" required minlength="10" autocomplete="new-password" dir="ltr">
      </div>
      <button class="btn btn--primary btn--block" type="submit">إنشاء الحساب</button>
    </form>
@endsection
