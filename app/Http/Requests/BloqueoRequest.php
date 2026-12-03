<?php

namespace App\Http\Requests;

use App\Models\Bloqueo;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class BloqueoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();

        if ($usuario === null || ! $usuario->tieneRol(User::ROL_MEDICO) || $usuario->medico === null) {
            return false;
        }

        // Al editar, el bloqueo tiene que ser del médico que hace la petición.
        $bloqueo = $this->route('bloqueo');

        return ! $bloqueo instanceof Bloqueo
            || (int) $bloqueo->medico_id === (int) $usuario->medico->id;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'inicia_en' => ['required', 'date'],
            'termina_en' => ['required', 'date', 'after:inicia_en'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * El bloqueo debe terminar en el futuro y no puede cruzarse con otro
     * bloqueo del mismo médico.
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

                $inicio = Carbon::parse((string) $this->input('inicia_en'));
                $fin = Carbon::parse((string) $this->input('termina_en'));

                if ($fin->isPast()) {
                    $validator->errors()->add(
                        'termina_en',
                        'El bloqueo debe terminar en una fecha y hora futuras.'
                    );

                    return;
                }

                $medico = $this->user()?->medico;

                if ($medico === null) {
                    return;
                }

                $actual = $this->route('bloqueo');
                $ignorarId = $actual instanceof Bloqueo ? $actual->id : null;

                $cruce = Bloqueo::query()
                    ->where('medico_id', $medico->id)
                    ->when($ignorarId !== null, fn ($query) => $query->where('id', '!=', $ignorarId))
                    ->where('inicia_en', '<', $fin)
                    ->where('termina_en', '>', $inicio)
                    ->first();

                if ($cruce !== null) {
                    $validator->errors()->add(
                        'inicia_en',
                        'Se cruza con otro bloqueo tuyo del '
                            .$cruce->inicia_en->format('d/m/Y H:i').' al '
                            .$cruce->termina_en->format('d/m/Y H:i').'.'
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'inicia_en.required' => 'La fecha y hora de inicio son obligatorias.',
            'inicia_en.date' => 'La fecha y hora de inicio no son válidas.',
            'termina_en.required' => 'La fecha y hora de fin son obligatorias.',
            'termina_en.date' => 'La fecha y hora de fin no son válidas.',
            'termina_en.after' => 'El fin del bloqueo debe ser posterior al inicio.',
            'motivo.max' => 'El motivo no puede pasar de 255 caracteres.',
        ];
    }
}
