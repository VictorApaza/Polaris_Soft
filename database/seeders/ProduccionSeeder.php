<?php

namespace Database\Seeders;

use App\Models\MotivoInhabilitacion;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Datos mínimos para PRODUCCIÓN (sin cuentas de prueba ni datos de ejemplo). Es seguro correrlo varias veces.
 *
 *   php artisan db:seed --class=ProduccionSeeder --force
 *
 * - Crea las causas de inhabilitación (catálogo de RQ4) si no existen.
 * - Crea UN administrador inicial solo si todavía no existe ningún administrador. Su correo y contraseña salen del
 *   .env (ADMIN_EMAIL y ADMIN_PASSWORD). Si ADMIN_PASSWORD está vacío, genera una contraseña aleatoria y la muestra
 *   una sola vez en pantalla. Cámbiala en el primer ingreso.
 * Los ambientes, docentes, materias y estudiantes se cargan desde el propio sistema.
 */
class ProduccionSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            'Deuda económica pendiente',
            'Documentación incompleta',
            'Suspensión disciplinaria',
            'Requisito académico no cumplido',
            'Otro',
        ] as $descripcion) {
            MotivoInhabilitacion::firstOrCreate(['descripcion' => $descripcion]);
        }

        if (User::where('rol', 'administrador')->exists()) {
            $this->command?->info('Ya existe un administrador: no se crea otro.');

            return;
        }

        $correo = strtolower(trim((string) env('ADMIN_EMAIL', '')));
        if ($correo === '' || ! filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $this->command?->error('Define ADMIN_EMAIL (un correo válido) en el .env y vuelve a ejecutar este seeder.');

            return;
        }

        $contrasena = (string) env('ADMIN_PASSWORD', '');
        $generada = false;
        if ($contrasena === '') {
            $contrasena = Str::random(14);
            $generada = true;
        }

        User::create([
            'name' => 'Administrador SCIEM',
            'nombre' => 'Administrador',
            'apellido' => 'SCIEM',
            'grado' => 'Licenciado(a)',
            'email' => $correo,
            'password' => $contrasena,
            'rol' => 'administrador',
            'estado' => 'activo',
        ]);

        $this->command?->info("Administrador creado: {$correo}");
        if ($generada) {
            $this->command?->warn("Contraseña temporal (anótala, no se vuelve a mostrar): {$contrasena}");
        }
        $this->command?->warn('Cambia la contraseña en el primer ingreso y borra ADMIN_PASSWORD del .env.');
    }
}
