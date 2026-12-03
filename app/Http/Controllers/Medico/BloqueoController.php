<?php

namespace App\Http\Controllers\Medico;

use App\Http\Controllers\Controller;
use App\Http\Requests\BloqueoRequest;
use App\Models\Bloqueo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class BloqueoController extends Controller
{
    public function store(BloqueoRequest $request): RedirectResponse
    {
        $medico = $request->user()?->medico;

        abort_if($medico === null, 403, 'Tu usuario no tiene un perfil de médico.');

        $datos = $request->validated();

        $medico->bloqueos()->create([
            'inicia_en' => Carbon::parse((string) $datos['inicia_en']),
            'termina_en' => Carbon::parse((string) $datos['termina_en']),
            'motivo' => $datos['motivo'] ?? null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bloqueo creado correctamente.']);

        return redirect()->route('medico.horarios.index');
    }

    public function update(BloqueoRequest $request, Bloqueo $bloqueo): RedirectResponse
    {
        $datos = $request->validated();

        $bloqueo->update([
            'inicia_en' => Carbon::parse((string) $datos['inicia_en']),
            'termina_en' => Carbon::parse((string) $datos['termina_en']),
            'motivo' => $datos['motivo'] ?? null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bloqueo actualizado correctamente.']);

        return redirect()->route('medico.horarios.index');
    }

    /**
     * Quitar un bloqueo no modifica ninguna cita existente.
     */
    public function destroy(Request $request, Bloqueo $bloqueo): RedirectResponse
    {
        $medico = $request->user()?->medico;

        abort_if($medico === null, 403, 'Tu usuario no tiene un perfil de médico.');
        abort_unless((int) $bloqueo->medico_id === (int) $medico->id, 403, 'Solo puedes quitar tus propios bloqueos.');

        $bloqueo->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Bloqueo quitado correctamente.']);

        return redirect()->route('medico.horarios.index');
    }
}
