<?php

namespace App\Http\Controllers\Medico;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Models\Paciente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class MisPacientesController extends Controller
{
    /**
     * Pacientes que el médico ya atendió (al menos una consulta finalizada suya).
     */
    public function index(Request $request): Response
    {
        $medico = $request->user()?->medico;
        $buscar = trim((string) $request->string('buscar'));

        // Un usuario médico sin perfil todavía no tiene pacientes: lista vacía.
        if ($medico === null) {
            return Inertia::render('mis-pacientes/index', [
                'pacientes' => [],
                'filtros' => ['buscar' => $buscar],
            ]);
        }

        // Una consulta finalizada es una cita de este médico en estado "atendida".
        $consultasFinalizadas = fn (Builder $query) => $query
            ->where('medico_id', $medico->id)
            ->where('estado', Cita::ESTADO_ATENDIDA);

        $pacientes = Paciente::query()
            ->with('usuario')
            ->whereHas('citas', $consultasFinalizadas)
            ->withCount(['citas as total_consultas' => $consultasFinalizadas])
            ->withMax(['citas as ultima_consulta' => $consultasFinalizadas], 'inicia_en')
            ->when($buscar !== '', fn (Builder $query) => $query->where(function (Builder $filtro) use ($buscar) {
                $filtro->whereHas(
                    'usuario',
                    fn (Builder $usuario) => $usuario->where('name', 'like', '%'.$buscar.'%')
                )->orWhere('documento', 'like', '%'.$buscar.'%');
            }))
            ->get()
            ->sortBy(fn (Paciente $paciente) => $paciente->usuario->name)
            ->values()
            ->map(function (Paciente $paciente): array {
                $ultimaConsulta = $paciente->getAttribute('ultima_consulta');

                return [
                    'id' => $paciente->id,
                    'nombre' => $paciente->usuario->name,
                    'documento' => $paciente->documento,
                    'edad' => $paciente->fecha_nacimiento?->age,
                    'ultima_consulta' => $ultimaConsulta !== null
                        ? Carbon::parse((string) $ultimaConsulta)->toDateString()
                        : null,
                    'total_consultas' => (int) $paciente->getAttribute('total_consultas'),
                ];
            });

        return Inertia::render('mis-pacientes/index', [
            'pacientes' => $pacientes,
            'filtros' => ['buscar' => $buscar],
        ]);
    }
}
