<?php

namespace App\Http\Controllers\Medico;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarHorarioRequest;
use App\Models\Bloqueo;
use App\Models\Horario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class HorarioMedicoController extends Controller
{
    public const DIAS = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    public const DURACIONES = [15, 20, 30, 40, 45, 60];

    public function index(Request $request): Response
    {
        $medico = $request->user()?->medico;

        abort_if($medico === null, 403, 'Tu usuario no tiene un perfil de médico.');

        $horarios = $medico->horarios()
            ->orderBy('hora_inicio')
            ->get()
            ->groupBy('dia_semana');

        $dias = [];

        foreach (self::DIAS as $numero => $nombre) {
            $intervalos = collect($horarios->get($numero, []))
                ->map(fn (Horario $horario) => [
                    'hora_inicio' => substr((string) $horario->hora_inicio, 0, 5),
                    'hora_fin' => substr((string) $horario->hora_fin, 0, 5),
                ])
                ->values()
                ->all();

            $dias[] = [
                'dia_semana' => $numero,
                'nombre' => $nombre,
                'activo' => $intervalos !== [],
                'intervalos' => $intervalos,
            ];
        }

        // Las duraciones sugeridas, más la que el médico ya tenga guardada.
        $duraciones = collect(self::DURACIONES)
            ->push((int) $medico->duracion_cita)
            ->unique()
            ->sort()
            ->values()
            ->all();

        $bloqueos = $medico->bloqueos()
            ->where('termina_en', '>=', now())
            ->orderBy('inicia_en')
            ->get()
            ->map(fn (Bloqueo $bloqueo) => [
                'id' => $bloqueo->id,
                'inicia_en' => $bloqueo->inicia_en->format('Y-m-d\TH:i'),
                'termina_en' => $bloqueo->termina_en->format('Y-m-d\TH:i'),
                'motivo' => $bloqueo->motivo,
            ])
            ->values()
            ->all();

        return Inertia::render('medico/horarios', [
            'dias' => $dias,
            'duracion_cita' => (int) $medico->duracion_cita,
            'duraciones' => $duraciones,
            'bloqueos' => $bloqueos,
        ]);
    }

    public function update(GuardarHorarioRequest $request): RedirectResponse
    {
        $medico = $request->user()?->medico;

        abort_if($medico === null, 403, 'Tu usuario no tiene un perfil de médico.');

        $datos = $request->validated();

        DB::transaction(function () use ($medico, $datos): void {
            $medico->update(['duracion_cita' => $datos['duracion_cita']]);

            $medico->horarios()->delete();

            foreach ($datos['dias'] as $dia) {
                if (! $dia['activo']) {
                    continue;
                }

                foreach ($dia['intervalos'] as $intervalo) {
                    $medico->horarios()->create([
                        'dia_semana' => $dia['dia_semana'],
                        'hora_inicio' => $intervalo['hora_inicio'],
                        'hora_fin' => $intervalo['hora_fin'],
                    ]);
                }
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Horario guardado correctamente.']);

        return redirect()->route('medico.horarios.index');
    }
}
