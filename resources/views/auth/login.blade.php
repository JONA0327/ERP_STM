<x-layouts.auth>
    <form method="POST" action="{{ route('login') }}">
        @csrf

        <a href="/" class="ad-auth-logo"><h4 class="text-center">ERP STM</h4></a>

        <h2><span class="primary">¡Bienvenido!</span></h2>
        <p>Introduzca Sus Datos Para Continuar</p>

        <x-auth.errors />

        <div class="ad-auth-form">
            <x-auth.field type="email" name="email" placeholder="Email" :value="old('email')" class="mb-30">
                <x-icons.email-icon />
            </x-auth.field>
            <x-auth.field type="password" name="password" placeholder="Contraseña">
                <x-icons.lock-icon />
            </x-auth.field>
        </div>

        <div class="ad-other-feilds">
            <div class="ad-checkbox">
                <label><input type="checkbox" name="remember" class="ad-checkbox"><span>Recordarme</span></label>
            </div>
        </div>

        <div class="ad-auth-btn">
            <input type="submit" class="btn btn-primary" value="Iniciar Sesión">
        </div>

        <p class="ad-register-text">¿Aún no se registra? <a href="{{ route('register') }}">Regístrese aquí</a></p>
    </form>
</x-layouts.auth>
