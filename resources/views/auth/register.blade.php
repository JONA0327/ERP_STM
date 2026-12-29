<x-layouts.auth>
    <form method="POST" action="{{ route('register') }}">
        @csrf

        <a href="/" class="ad-auth-logo"><h4 class="text-center">ERP STM</h4></a>

        <h2><span class="primary">Crear cuenta</span></h2>
        <p>Introduzca Sus Datos Para Registrarse</p>

        <x-auth.errors />

        <div class="ad-auth-form">
            <x-auth.field name="name" placeholder="Nombre completo" :value="old('name')" class="mb-30">
                <x-icons.person-icon />
            </x-auth.field>
            <x-auth.field type="email" name="email" placeholder="Correo" :value="old('email')" class="mb-30">
                <x-icons.email-icon />
            </x-auth.field>
            <x-auth.field type="password" name="password" placeholder="Contraseña (mínimo 8 caracteres)" class="mb-30">
                <x-icons.lock-icon />
            </x-auth.field>
            <x-auth.field type="password" name="password_confirmation" placeholder="Confirmar contraseña" class="mb-30">
                <x-icons.lock-icon />
            </x-auth.field>
        </div>

        <div class="ad-auth-btn">
            <input type="submit" class="btn btn-primary" value="Registrarse">
        </div>

        <p class="ad-register-text">¿Ya tiene cuenta? <a href="{{ route('login') }}">Inicie sesión</a></p>
    </form>
</x-layouts.auth>
