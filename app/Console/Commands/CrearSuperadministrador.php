<?php

namespace App\Console\Commands;

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class CrearSuperadministrador extends Command
{
    protected $signature = 'erp:superadmin {email : Correo de la cuenta, existente o nueva}';

    protected $description = 'Designa un Superadministrador (crea la cuenta si no existe)';

    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $user = User::withTrashed()->where('email', $email)->first();
        $datos = null;

        if ($motivo = $this->rechazo($user)) {
            $this->error($motivo);

            return self::FAILURE;
        }

        // Las preguntas van antes de la transacción para no retener el bloqueo mientras se escribe.
        if (! $user) {
            $datos = [
                'name' => $this->ask('Nombre'),
                'email' => $email,
                'password' => $this->secret('Contraseña (mínimo 8 caracteres)'),
                'password_confirmation' => $this->secret('Repite la contraseña'),
            ];

            $validacion = Validator::make($datos, [
                'name' => 'required|string|max:255',
                'email' => 'required|email|max:255',
                'password' => ['required', 'confirmed', 'not_in:password', Password::defaults()],
            ]);

            if ($validacion->fails()) {
                foreach ($validacion->errors()->all() as $mensaje) {
                    $this->error($mensaje);
                }

                return self::FAILURE;
            }
        }

        $motivo = DB::transaction(function () use ($email, $datos) {
            $rol = Role::where('clave', Role::SUPERADMIN)->lockForUpdate()->sole();
            // Se relee ya con el bloqueo: la cuenta pudo crearse o deshabilitarse mientras se preguntaba.
            $user = User::withTrashed()->where('email', $email)->lockForUpdate()->first();

            if ($motivo = $this->rechazo($user)) {
                return $motivo;
            }

            if (! $user) {
                if (! $datos) {
                    return 'La cuenta cambió mientras se ejecutaba. Vuelve a intentarlo.';
                }

                $user = User::create($datos);
                Auditoria::registrar('usuario.creado', $user, despues: $user->only('name', 'email'));
            }

            $antes = $user->roles()->pluck('nombre')->all();

            // Un solo rol por usuario: sustituye al que tuviera.
            if ($user->roles()->sync([$rol->id])['attached']) {
                $retirados = $user->permisosAdicionales();
                DB::table('user_permissions')->where('user_id', $user->id)->delete();
                Auditoria::registrar('superadministrador.asignado', $user, ['roles' => $antes, 'permisos' => $retirados], ['roles' => [$rol->nombre]]);
            }
        });

        if ($motivo) {
            $this->error($motivo);

            return self::FAILURE;
        }

        $this->info("$email es Superadministrador.");

        return self::SUCCESS;
    }

    private function rechazo(?User $user): ?string
    {
        return match (true) {
            $user === null => null,
            ! $user->activo() => 'La cuenta está deshabilitada o eliminada.',
            Hash::check('password', $user->password) => 'La cuenta usa una contraseña conocida. Cámbiala antes de darle acceso total.',
            default => null,
        };
    }
}
