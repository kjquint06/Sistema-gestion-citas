<?php

namespace Database\Seeders;

use App\Models\Bloqueo;
use App\Models\Cita;
use App\Models\Consulta;
use App\Models\Medico;
use App\Models\Paciente;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class EspacioMedicoSeeder extends Seeder
{
    public function run(): void
    {
        $medico = User::where('email', 'medico@clinica.test')->first()?->medico;

        if ($medico === null) {
            $this->command->warn('No existe el médico de prueba: ejecuta primero MedicoSeeder.');

            return;
        }

        $this->crearHorarios($medico);
        $this->crearPacientes($medico);
        $this->crearBloqueos($medico);
    }

    /**
     * Horario de lunes a viernes, solo si el médico todavía no tiene ninguno.
     */
    private function crearHorarios(Medico $medico): void
    {
        if ($medico->horarios()->exists()) {
            return;
        }

        foreach (range(1, 5) as $dia) {
            foreach ([['08:00', '12:00'], ['14:00', '17:00']] as [$inicio, $fin]) {
                $medico->horarios()->create([
                    'dia_semana' => $dia,
                    'hora_inicio' => $inicio,
                    'hora_fin' => $fin,
                ]);
            }
        }
    }

    /**
     * Pacientes ya atendidos por el médico (con consultas finalizadas) y uno
     * que solo tiene una cita pendiente, que no debe salir en Mis pacientes.
     */
    private function crearPacientes(Medico $medico): void
    {
        $pacientes = [
            [
                'usuario' => ['name' => 'Marta Ríos', 'email' => 'marta.rios@clinica.test'],
                'datos' => [
                    'documento' => '0501-1990-07788',
                    'fecha_nacimiento' => '1990-05-18',
                    'sexo' => 'Femenino',
                    'direccion' => 'Col. Rivera Hernández, San Pedro Sula',
                    'contacto_emergencia' => 'Luis Ríos - 96543210',
                ],
                'dia' => 'last tuesday',
                'hora' => 9,
                'consultas' => 3,
            ],
            [
                'usuario' => ['name' => 'Pedro Castillo', 'email' => 'pedro.castillo@clinica.test'],
                'datos' => [
                    'documento' => '0501-1975-03321',
                    'fecha_nacimiento' => '1975-09-03',
                    'sexo' => 'Masculino',
                    'direccion' => 'Barrio Suyapa, San Pedro Sula',
                    'contacto_emergencia' => 'Rosa Castillo - 95432109',
                ],
                'dia' => 'last wednesday',
                'hora' => 10,
                'consultas' => 2,
            ],
            [
                'usuario' => ['name' => 'Sofía Herrera', 'email' => 'sofia.herrera@clinica.test'],
                'datos' => [
                    'documento' => '0502-1998-05566',
                    'fecha_nacimiento' => '1998-01-27',
                    'sexo' => 'Femenino',
                    'direccion' => 'Res. El Paraíso, Choloma',
                    'contacto_emergencia' => 'Carmen Herrera - 94321098',
                ],
                'dia' => null,
                'hora' => 9,
                'consultas' => 0,
            ],
        ];

        $ejemplos = [
            [
                'sintomas' => 'Dolor de cabeza y cansancio desde hace tres días',
                'diagnostico' => 'Cefalea tensional',
                'notas' => 'Descanso, hidratación y control si persiste.',
                'signos_vitales' => ['presion' => '120/80', 'temperatura' => 36.8, 'frecuencia_cardiaca' => 76, 'peso' => 66],
            ],
            [
                'sintomas' => 'Tos seca y malestar de garganta',
                'diagnostico' => 'Faringitis leve',
                'notas' => 'Líquidos tibios y evitar cambios bruscos de temperatura.',
                'signos_vitales' => ['presion' => '115/75', 'temperatura' => 37.2, 'frecuencia_cardiaca' => 80, 'peso' => 66],
            ],
            [
                'sintomas' => 'Control de rutina, sin molestias',
                'diagnostico' => 'Paciente sano',
                'notas' => 'Se recomienda control anual.',
                'signos_vitales' => ['presion' => '118/76', 'temperatura' => 36.5, 'frecuencia_cardiaca' => 70, 'peso' => 67],
            ],
        ];

        $duracion = (int) ($medico->duracion_cita ?: 30);

        foreach ($pacientes as $item) {
            $usuario = User::updateOrCreate(
                ['email' => $item['usuario']['email']],
                $item['usuario'] + [
                    'rol' => User::ROL_PACIENTE,
                    'telefono' => '99999999',
                    'password' => 'password',
                    'email_verified_at' => now(),
                ]
            );

            $paciente = Paciente::updateOrCreate(
                ['usuario_id' => $usuario->id],
                $item['datos']
            );

            // Consultas finalizadas en semanas pasadas (cita atendida con su consulta).
            for ($i = 0; $i < $item['consultas']; $i++) {
                $inicio = Carbon::parse((string) $item['dia'])->subWeeks($i)->setTime($item['hora'], 0);

                $cita = $this->crearCita($medico, $paciente, $inicio, $duracion, Cita::ESTADO_ATENDIDA, 'Control general');

                $ejemplo = $ejemplos[$i % count($ejemplos)];

                Consulta::firstOrCreate(
                    ['cita_id' => $cita->id],
                    [
                        'sintomas' => $ejemplo['sintomas'],
                        'diagnostico' => $ejemplo['diagnostico'],
                        'notas' => $ejemplo['notas'],
                        'signos_vitales' => $ejemplo['signos_vitales'],
                    ]
                );
            }

            // Paciente sin consultas: solo una cita pendiente futura.
            if ($item['consultas'] === 0) {
                $inicio = Carbon::parse('next thursday')->setTime($item['hora'], 0);

                $this->crearCita($medico, $paciente, $inicio, $duracion, Cita::ESTADO_PENDIENTE, 'Primera consulta');
            }
        }
    }

    private function crearCita(Medico $medico, Paciente $paciente, Carbon $inicio, int $duracion, string $estado, string $motivo): Cita
    {
        return Cita::firstOrCreate(
            ['medico_id' => $medico->id, 'inicia_en' => $inicio],
            [
                'paciente_id' => $paciente->id,
                'termina_en' => $inicio->copy()->addMinutes($duracion),
                'estado' => $estado,
                'motivo' => $motivo,
            ]
        );
    }

    /**
     * Dos bloqueos futuros de ejemplo.
     */
    private function crearBloqueos(Medico $medico): void
    {
        $viernes = Carbon::parse('next friday');

        $bloqueos = [
            [$viernes->copy()->setTime(14, 0), $viernes->copy()->setTime(17, 0), 'Capacitación del personal'],
            [$viernes->copy()->addWeek()->setTime(8, 0), $viernes->copy()->addWeek()->setTime(17, 0), 'Congreso médico'],
        ];

        foreach ($bloqueos as [$inicio, $fin, $motivo]) {
            Bloqueo::firstOrCreate(
                ['medico_id' => $medico->id, 'inicia_en' => $inicio],
                ['termina_en' => $fin, 'motivo' => $motivo]
            );
        }
    }
}
