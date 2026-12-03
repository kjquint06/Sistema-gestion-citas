<?php

namespace App\Http\Requests;

use App\Http\Controllers\Medico\HorarioMedicoController;
use App\Models\Cita;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class GuardarHorarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();

        return $usuario !== null
            && $usuario->tieneRol(User::ROL_MEDICO)
            && $usuario->medico !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'duracion_cita' => ['required', 'integer', 'between:10,120'],
            'dias' => ['required', 'array', 'size:7'],
            'dias.*.dia_semana' => ['required', 'integer', 'between:1,7', 'distinct'],
            'dias.*.activo' => ['required', 'boolean'],
            'dias.*.intervalos' => ['present', 'array'],
            'dias.*.intervalos.*.hora_inicio' => ['required', 'date_format:H:i'],
            'dias.*.intervalos.*.hora_fin' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * Los intervalos de un mismo día no pueden cruzarse y no se pueden dejar
     * citas vigentes fuera del nuevo horario.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $porDia = $this->validarIntervalos($validator);

                if ($porDia === null) {
                    return;
                }

                $this->validarCitasVigentes($validator, $porDia);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'duracion_cita.required' => 'La duración de la consulta es obligatoria.',
            'duracion_cita.integer' => 'La duración de la consulta debe ser un número de minutos.',
            'duracion_cita.between' => 'La duración de la consulta debe estar entre 10 y 120 minutos.',
            'dias.required' => 'El horario semanal es obligatorio.',
            'dias.size' => 'El horario debe incluir los 7 días de la semana.',
            'dias.*.intervalos.*.hora_inicio.required' => 'La hora de inicio es obligatoria.',
            'dias.*.intervalos.*.hora_inicio.date_format' => 'Escribe la hora de inicio con formato HH:MM.',
            'dias.*.intervalos.*.hora_fin.required' => 'La hora de fin es obligatoria.',
            'dias.*.intervalos.*.hora_fin.date_format' => 'Escribe la hora de fin con formato HH:MM.',
        ];
    }

    /**
     * Revisa los intervalos de los días activos. Devuelve, por día, los
     * intervalos ordenados por hora, o null si encontró algún error.
     *
     * @return array<int, array<int, array{inicio: string, fin: string}>>|null
     */
    private function validarIntervalos(Validator $validator): ?array
    {
        $porDia = [];
        $hayErrores = false;

        foreach ((array) $this->input('dias', []) as $posicion => $dia) {
            if (! filter_var($dia['activo'], FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $numero = (int) $dia['dia_semana'];
            $nombre = HorarioMedicoController::DIAS[$numero];
            $intervalos = array_values((array) $dia['intervalos']);

            if ($intervalos === []) {
                $validator->errors()->add(
                    "dias.{$posicion}.intervalos",
                    "Agrega al menos un intervalo el {$nombre} o desactiva el día."
                );
                $hayErrores = true;

                continue;
            }

            $correctos = [];

            foreach ($intervalos as $indice => $intervalo) {
                if ($intervalo['hora_fin'] <= $intervalo['hora_inicio']) {
                    $validator->errors()->add(
                        "dias.{$posicion}.intervalos.{$indice}.hora_fin",
                        'La hora de fin debe ser posterior a la hora de inicio.'
                    );
                    $hayErrores = true;

                    continue;
                }

                $correctos[] = [
                    'indice' => $indice,
                    'inicio' => (string) $intervalo['hora_inicio'],
                    'fin' => (string) $intervalo['hora_fin'],
                ];
            }

            usort($correctos, fn (array $a, array $b): int => strcmp($a['inicio'], $b['inicio']));

            for ($i = 1; $i < count($correctos); $i++) {
                if ($correctos[$i]['inicio'] < $correctos[$i - 1]['fin']) {
                    $validator->errors()->add(
                        "dias.{$posicion}.intervalos.{$correctos[$i]['indice']}.hora_inicio",
                        "Se cruza con otro intervalo del {$nombre}."
                    );
                    $hayErrores = true;
                }
            }

            $porDia[$numero] = array_map(
                fn (array $correcto): array => ['inicio' => $correcto['inicio'], 'fin' => $correcto['fin']],
                $correctos
            );
        }

        return $hayErrores ? null : $porDia;
    }

    /**
     * @param  array<int, array<int, array{inicio: string, fin: string}>>  $porDia
     */
    private function validarCitasVigentes(Validator $validator, array $porDia): void
    {
        $medico = $this->user()?->medico;

        if ($medico === null) {
            return;
        }

        $fuera = Cita::query()
            ->where('medico_id', $medico->id)
            ->whereNotIn('estado', [
                Cita::ESTADO_CANCELADA,
                Cita::ESTADO_ATENDIDA,
                Cita::ESTADO_INASISTENCIA,
            ])
            ->where('inicia_en', '>=', now()->startOfDay())
            ->get()
            ->filter(function (Cita $cita) use ($porDia): bool {
                $inicio = $cita->inicia_en->format('H:i');
                $fin = $cita->termina_en->format('H:i');

                foreach ($porDia[$cita->inicia_en->dayOfWeekIso] ?? [] as $intervalo) {
                    if ($inicio >= $intervalo['inicio'] && $fin <= $intervalo['fin']) {
                        return false;
                    }
                }

                return true;
            })
            ->count();

        if ($fuera > 0) {
            $validator->errors()->add(
                'dias',
                $fuera === 1
                    ? 'No se puede guardar: 1 cita vigente quedaría fuera de tu horario. Reprográmala o cancélala primero.'
                    : "No se puede guardar: {$fuera} citas vigentes quedarían fuera de tu horario. Reprográmalas o cancélalas primero."
            );
        }
    }
}
