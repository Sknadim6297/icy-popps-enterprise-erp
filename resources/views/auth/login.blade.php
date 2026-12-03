@extends('layouts.app')

@section('title', 'Sign In — Icy Popps ERP')

@push('styles')
<style>
  html, body {
    overflow: auto !important;
    height: auto !important;
    min-height: 100vh;
  }
  body {
    background:
      radial-gradient(1200px 600px at 10% -10%, #e0f2fe 0%, transparent 55%),
      radial-gradient(900px 500px at 100% 0%, #eef2ff 0%, transparent 50%),
      var(--bg-canvas);
  }
  .login-shell {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 28px 16px;
  }
  .login-card {
    width: 100%;
    max-width: 420px;
    background: var(--bg-card);
    border: 1px solid var(--border-light);
    border-radius: 14px;
    box-shadow: 0 18px 40px rgba(15, 23, 42, 0.08);
    overflow: hidden;
  }
  .login-brand {
    background: var(--bg-sidebar);
    padding: 22px 24px;
    display: flex;
    align-items: center;
    gap: 12px;
  }
  .login-brand .brand-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
  }
  .login-body-inner {
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 14px;
  }
  .login-title {
    font-size: 18px;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--text-main);
  }
  .login-sub {
    font-size: 12px;
    color: var(--text-muted);
    margin-top: -6px;
    margin-bottom: 4px;
  }
  .login-error {
    background: var(--rose-50);
    color: var(--rose-600);
    border: 1px solid #fecaca;
    border-radius: 8px;
    padding: 10px 12px;
    font-size: 12px;
    font-weight: 600;
  }
  .login-actions {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-top: 4px;
  }
  .remember-row {
    display: flex;
    align-items: center;
    gap: 7px;
    font-size: 12px;
    color: var(--text-sub);
    font-weight: 600;
  }
  .login-foot {
    font-size: 11px;
    color: var(--text-muted);
    text-align: center;
    padding: 0 24px 20px;
  }
</style>
@endpush

@section('body')
  <div class="login-shell">
    <div class="login-card">
      <div class="login-brand">
        <div class="brand-icon">
          <i data-lucide="snowflake" style="width: 20px; height: 20px;"></i>
        </div>
        <div>
          <div class="brand-title">ICY POPPS ERP</div>
          <div class="brand-sub">Enterprise Session Gate</div>
        </div>
      </div>

      <form method="POST" action="{{ route('login') }}" class="login-body-inner">
        @csrf
        <div class="login-title">Sign in to continue</div>
        <div class="login-sub">Session-based authentication with hashed passwords and CSRF protection.</div>

        @if ($errors->any())
          <div class="login-error">{{ $errors->first() }}</div>
        @endif

        <div class="form-group">
          <label class="form-label" for="email">Email</label>
          <input id="email" type="email" name="email" value="{{ old('email') }}" class="control" placeholder="owner@icypopps.local" required autofocus>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <input id="password" type="password" name="password" class="control" placeholder="••••••••" required>
        </div>

        <div class="login-actions">
          <label class="remember-row">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            Remember me
          </label>
          <button type="submit" class="btn btn-primary">
            <i data-lucide="log-in" style="width: 14px; height: 14px;"></i>
            Sign In
          </button>
        </div>
      </form>

      <div class="login-foot">
        Demo: <span class="num">owner@icypopps.local</span> / <span class="num">password</span>
        · Prototype role switch is UI-only and is not real authorization.
      </div>
    </div>
  </div>
  <script>lucide.createIcons();</script>
@endsection
