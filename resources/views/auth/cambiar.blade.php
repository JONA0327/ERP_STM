<x-layouts.auth>
    <form method="POST" action="{{ route('password.actualizar') }}">
        @csrf
        @method('PUT')

        <h2><span class="primary">Cambiar contraseña</span></h2>
        @if (auth()->user()->debe_cambiar_desde)
            <p>Tu contraseña es temporal: elige una propia para continuar.</p>
        @endif

        <x-auth.errors />

        <div class="text-left">
            <div class="form-group">
                <label for="current_password">Contraseña actual</label>
                <input type="password" class="form-control" id="current_password" name="current_password" autocomplete="current-password" required>
            </div>
            <div class="form-group">
                <label for="password">Contraseña nueva (mínimo 8 caracteres)</label>
                <input type="password" class="form-control" id="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required>
            </div>
            <div class="form-group">
                <label for="password_confirmation">Repite la contraseña nueva</label>
                <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required>
            </div>
            <label><input type="checkbox" id="ver-contrasenas"> Mostrar contraseñas</label>
        </div>

        <div class="ad-auth-btn">
            <button type="submit" class="btn btn-primary">Cambiar contraseña</button>
        </div>
    </form>

    @if (auth()->user()->debe_cambiar_desde)
        <form method="POST" action="{{ route('logout') }}" class="mt-3">
            @csrf
            <button type="submit" class="btn btn-link">Cerrar sesión</button>
        </form>
    @else
        <p class="ad-register-text mt-3"><a href="{{ route('dashboard') }}">Cancelar</a></p>
    @endif

    <script>
        document.getElementById('ver-contrasenas').addEventListener('change', function () {
            var tipo = this.checked ? 'text' : 'password';
            ['current_password', 'password', 'password_confirmation'].forEach(function (id) { document.getElementById(id).type = tipo; });
        });
    </script>
</x-layouts.auth>
