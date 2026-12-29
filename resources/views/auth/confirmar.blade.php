<x-layouts.auth>
    <form method="POST" action="{{ route('password.confirm.guardar') }}">
        @csrf

        <h2><span class="primary">Confirma tu contraseña</span></h2>
        <p>Es una operación sensible.</p>

        <x-auth.errors />

        <div class="ad-auth-form">
            <x-auth.field type="password" name="password" placeholder="Contraseña">
                <x-icons.lock-icon />
            </x-auth.field>
        </div>

        <div class="ad-auth-btn">
            <input type="submit" class="btn btn-primary" value="Confirmar">
        </div>
        <p class="ad-register-text mt-3"><a href="{{ route('dashboard') }}">Cancelar</a></p>
    </form>
</x-layouts.auth>
