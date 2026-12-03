<?php

use App\Models\Bloqueo;
use App\Models\Cita;
use App\Models\Medico;
use App\Models\User;
use Carbon\CarbonInterface;

require_once __DIR__.'/Concerns/AgendaHelpers.php';

/**
 * Cuerpo del formulario de bloqueos (el mismo formato que envía un campo datetime-local).
 *
 * @return array<string, mixed>
 */
function datosBloqueoMedico(CarbonInterface $inicio, CarbonInterface $fin, ?string $motivo = 'Congreso médico'): array
{
    return [
        'inicia_en' => $inicio->format('Y-m-d\TH:i'),
        'termina_en' => $fin->format('Y-m-d\TH:i'),
        'motivo' => $motivo,
    ];
}

function crearBloqueoMedico(Medico $medico, CarbonInterface $inicio, CarbonInterface $fin, ?string $motivo = null): Bloqueo
{
    return Bloqueo::create([
        'medico_id' => $medico->id,
        'inicia_en' => $inicio,
        'termina_en' => $fin,
        'motivo' => $motivo,
    ]);
}

beforeEach(function () {
    $this->lunes = agendaLunes();

    $this->ana = agendaMedico('Ana Morales', 30, 'Pediatría');
    $this->luis = agendaMedico('Luis Fuentes', 30, 'Cardiología');

    $this->carlos = agendaPaciente('Carlos Mejía');

    $this->inicio = $this->lunes->copy()->setTime(8, 0);
    $this->fin = $this->lunes->copy()->setTime(12, 0);
});

test('el médico crea un bloqueo de agenda', function () {
    $this->actingAs($this->ana->usuario)
        ->post(route('medico.bloqueos.store'), datosBloqueoMedico($this->inicio, $this->fin))
        ->assertRedirect(route('medico.horarios.index'))
        ->assertSessionHasNoErrors();

    $bloqueo = $this->ana->bloqueos()->first();

    expect($this->ana->bloqueos()->count())->toBe(1)
        ->and($bloqueo->motivo)->toBe('Congreso médico')
        ->and($bloqueo->inicia_en->format('Y-m-d H:i'))->toBe($this->inicio->format('Y-m-d H:i'))
        ->and($bloqueo->termina_en->format('Y-m-d H:i'))->toBe($this->fin->format('Y-m-d H:i'));
});

test('el motivo del bloqueo es opcional', function () {
    $this->actingAs($this->ana->usuario)
        ->post(route('medico.bloqueos.store'), datosBloqueoMedico($this->inicio, $this->fin, null))
        ->assertSessionHasNoErrors();

    expect($this->ana->bloqueos()->first()->motivo)->toBeNull();
});

test('crear un bloqueo valida los campos', function () {
    $this->actingAs($this->ana->usuario)
        ->post(route('medico.bloqueos.store'), [])
        ->assertSessionHasErrors(['inicia_en', 'termina_en']);

    $this->actingAs($this->ana->usuario)
        ->post(route('medico.bloqueos.store'), datosBloqueoMedico($this->inicio, $this->fin, str_repeat('a', 256)))
        ->assertSessionHasErrors('motivo');
});

test('el fin del bloqueo debe ser posterior al inicio', function () {
    $this->actingAs($this->ana->usuario)
        ->post(route('medico.bloqueos.store'), datosBloqueoMedico($this->fin, $this->inicio))
        ->assertSessionHasErrors('termina_en');

    expect($this->ana->bloqueos()->count())->toBe(0);
});

test('un bloqueo que ya terminó no se puede crear', function () {
    $this->actingAs($this->ana->usuario)
        ->post(route('medico.bloqueos.store'), datosBloqueoMedico(
            now()->subDays(3),
            now()->subDays(2)
        ))
        ->assertSessionHasErrors('termina_en');

    expect($this->ana->bloqueos()->count())->toBe(0);
});

test('no se puede crear un bloqueo que se cruza con otro del mismo médico', function () {
    crearBloqueoMedico($this->ana, $this->inicio, $this->fin);

    $this->actingAs($this->ana->usuario)
        ->post(route('medico.bloqueos.store'), datosBloqueoMedico(
            $this->lunes->copy()->setTime(11, 0),
            $this->lunes->copy()->setTime(14, 0)
        ))
        ->assertSessionHasErrors('inicia_en');

    expect($this->ana->bloqueos()->count())->toBe(1);
});

test('se pueden crear bloqueos seguidos o de otro médico', function () {
    crearBloqueoMedico($this->ana, $this->inicio, $this->fin);
    crearBloqueoMedico($this->luis, $this->inicio, $this->fin);

    // Empieza justo cuando termina el anterior.
    $this->actingAs($this->ana->usuario)
        ->post(route('medico.bloqueos.store'), datosBloqueoMedico(
            $this->fin->copy(),
            $this->lunes->copy()->setTime(14, 0)
        ))
        ->assertSessionHasNoErrors();

    expect($this->ana->bloqueos()->count())->toBe(2);
});

test('el médico edita su bloqueo', function () {
    $bloqueo = crearBloqueoMedico($this->ana, $this->inicio, $this->fin, 'Congreso');

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.bloqueos.update', $bloqueo), datosBloqueoMedico(
            $this->lunes->copy()->setTime(9, 0),
            $this->lunes->copy()->setTime(13, 0),
            'Capacitación'
        ))
        ->assertRedirect(route('medico.horarios.index'))
        ->assertSessionHasNoErrors();

    $bloqueo->refresh();

    expect($bloqueo->motivo)->toBe('Capacitación')
        ->and($bloqueo->inicia_en->format('H:i'))->toBe('09:00')
        ->and($bloqueo->termina_en->format('H:i'))->toBe('13:00');
});

test('al editar un bloqueo no se compara contra sí mismo', function () {
    $bloqueo = crearBloqueoMedico($this->ana, $this->inicio, $this->fin, 'Congreso');

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.bloqueos.update', $bloqueo), datosBloqueoMedico(
            $this->inicio,
            $this->fin,
            'Nuevo motivo'
        ))
        ->assertSessionHasNoErrors();

    expect($bloqueo->fresh()->motivo)->toBe('Nuevo motivo');
});

test('al editar un bloqueo no se puede cruzar con otro del médico', function () {
    $bloqueo = crearBloqueoMedico($this->ana, $this->inicio, $this->fin);
    crearBloqueoMedico($this->ana, $this->lunes->copy()->setTime(14, 0), $this->lunes->copy()->setTime(16, 0));

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.bloqueos.update', $bloqueo), datosBloqueoMedico(
            $this->inicio,
            $this->lunes->copy()->setTime(15, 0)
        ))
        ->assertSessionHasErrors('inicia_en');
});

test('quitar un bloqueo no modifica las citas existentes', function () {
    $bloqueo = crearBloqueoMedico($this->ana, $this->inicio, $this->fin);
    $cita = agendaCita($this->ana, $this->carlos, $this->lunes->copy()->setTime(9, 0), Cita::ESTADO_CONFIRMADA);

    $this->actingAs($this->ana->usuario)
        ->delete(route('medico.bloqueos.destroy', $bloqueo))
        ->assertRedirect(route('medico.horarios.index'));

    expect(Bloqueo::find($bloqueo->id))->toBeNull();

    $cita->refresh();

    expect($cita->estado)->toBe(Cita::ESTADO_CONFIRMADA)
        ->and($cita->inicia_en->format('Y-m-d H:i'))->toBe($this->lunes->copy()->setTime(9, 0)->format('Y-m-d H:i'));
});

test('el médico no puede editar ni quitar bloqueos de otro médico', function () {
    $ajeno = crearBloqueoMedico($this->luis, $this->inicio, $this->fin, 'De Luis');

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.bloqueos.update', $ajeno), datosBloqueoMedico(
            $this->lunes->copy()->setTime(9, 0),
            $this->lunes->copy()->setTime(10, 0),
            'Cambiado'
        ))
        ->assertForbidden();

    $this->actingAs($this->ana->usuario)
        ->delete(route('medico.bloqueos.destroy', $ajeno))
        ->assertForbidden();

    expect($ajeno->fresh())->not->toBeNull()
        ->and($ajeno->fresh()->motivo)->toBe('De Luis');
});

test('solo el médico con perfil puede gestionar bloqueos', function () {
    $datos = datosBloqueoMedico($this->inicio, $this->fin);
    $bloqueo = crearBloqueoMedico($this->ana, $this->inicio, $this->fin);

    foreach ([
        agendaUsuario(User::ROL_PACIENTE),
        agendaUsuario(User::ROL_RECEPCIONISTA),
        agendaAdmin(),
        agendaUsuario(User::ROL_MEDICO), // médico sin perfil
    ] as $usuario) {
        $this->actingAs($usuario)->post(route('medico.bloqueos.store'), $datos)->assertForbidden();
        $this->actingAs($usuario)->put(route('medico.bloqueos.update', $bloqueo), $datos)->assertForbidden();
        $this->actingAs($usuario)->delete(route('medico.bloqueos.destroy', $bloqueo))->assertForbidden();
    }

    expect(Bloqueo::count())->toBe(1);
});

test('un invitado es enviado al inicio de sesión', function () {
    $this->post(route('medico.bloqueos.store'), [])->assertRedirect(route('login'));
});
