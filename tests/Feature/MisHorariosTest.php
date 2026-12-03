<?php

use App\Models\Cita;
use App\Models\User;

require_once __DIR__.'/Concerns/AgendaHelpers.php';

/**
 * Arma el cuerpo del formulario de Mis horarios.
 *
 * @param  array<int, array<int, array{0: string, 1: string}>>  $intervalosPorDia
 * @return array<string, mixed>
 */
function datosHorarioSemanal(array $intervalosPorDia, int $duracion = 30): array
{
    $dias = [];

    foreach (range(1, 7) as $numero) {
        $intervalos = $intervalosPorDia[$numero] ?? [];

        $dias[] = [
            'dia_semana' => $numero,
            'activo' => $intervalos !== [],
            'intervalos' => array_map(
                fn (array $intervalo): array => [
                    'hora_inicio' => $intervalo[0],
                    'hora_fin' => $intervalo[1],
                ],
                $intervalos
            ),
        ];
    }

    return ['duracion_cita' => $duracion, 'dias' => $dias];
}

beforeEach(function () {
    $this->lunes = agendaLunes();

    $this->ana = agendaMedico('Ana Morales', 30, 'Pediatría');
    $this->luis = agendaMedico('Luis Fuentes', 30, 'Cardiología');

    $this->carlos = agendaPaciente('Carlos Mejía');
});

test('el médico guarda su horario semanal y la duración de la consulta', function () {
    agendaHorario($this->ana, 3, '08:00', '10:00');

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            1 => [['08:00', '12:00'], ['14:00', '17:00']],
            2 => [['09:00', '13:00']],
        ], 20))
        ->assertRedirect(route('medico.horarios.index'))
        ->assertSessionHasNoErrors();

    expect($this->ana->fresh()->duracion_cita)->toBe(20)
        ->and($this->ana->horarios()->count())->toBe(3)
        ->and($this->ana->horarios()->where('dia_semana', 1)->count())->toBe(2)
        ->and($this->ana->horarios()->where('dia_semana', 3)->count())->toBe(0);
});

test('desactivar un día quita sus intervalos', function () {
    agendaHorario($this->ana, 1, '08:00', '12:00');
    agendaHorario($this->ana, 2, '08:00', '12:00');

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            1 => [['08:00', '12:00']],
        ]))
        ->assertSessionHasNoErrors();

    expect($this->ana->horarios()->where('dia_semana', 2)->count())->toBe(0)
        ->and($this->ana->horarios()->where('dia_semana', 1)->count())->toBe(1);
});

test('dos intervalos seguidos del mismo día no se consideran un cruce', function () {
    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            1 => [['08:00', '12:00'], ['12:00', '14:00']],
        ]))
        ->assertSessionHasNoErrors();

    expect($this->ana->horarios()->count())->toBe(2);
});

test('no se pueden guardar intervalos que se cruzan el mismo día', function () {
    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            1 => [['08:00', '12:00'], ['11:00', '14:00']],
        ]))
        ->assertSessionHasErrors('dias.0.intervalos.1.hora_inicio');

    expect($this->ana->horarios()->count())->toBe(0);
});

test('la hora de fin debe ser posterior a la de inicio', function () {
    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            1 => [['12:00', '08:00']],
        ]))
        ->assertSessionHasErrors('dias.0.intervalos.0.hora_fin');
});

test('un día activo necesita al menos un intervalo', function () {
    $datos = datosHorarioSemanal([1 => [['08:00', '12:00']]]);
    $datos['dias'][1]['activo'] = true;

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), $datos)
        ->assertSessionHasErrors('dias.1.intervalos');
});

test('la duración y las horas se validan', function () {
    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            1 => [['8am', '12:00']],
        ], 5))
        ->assertSessionHasErrors(['duracion_cita', 'dias.0.intervalos.0.hora_inicio']);
});

test('no se guarda un horario que deja fuera una cita vigente', function () {
    agendaHorario($this->ana, 1, '08:00', '12:00');
    agendaCita($this->ana, $this->carlos, $this->lunes->copy()->setTime(9, 0));

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            1 => [['13:00', '17:00']],
        ], 20))
        ->assertSessionHasErrors('dias');

    // No cambió nada: ni el horario ni la duración.
    expect($this->ana->horarios()->count())->toBe(1)
        ->and(substr((string) $this->ana->horarios()->first()->hora_inicio, 0, 5))->toBe('08:00')
        ->and($this->ana->fresh()->duracion_cita)->toBe(30);
});

test('una cita cancelada no impide cambiar el horario', function () {
    agendaHorario($this->ana, 1, '08:00', '12:00');
    agendaCita($this->ana, $this->carlos, $this->lunes->copy()->setTime(9, 0), Cita::ESTADO_CANCELADA);

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            1 => [['13:00', '17:00']],
        ]))
        ->assertSessionHasNoErrors();

    expect(substr((string) $this->ana->horarios()->first()->hora_inicio, 0, 5))->toBe('13:00');
});

test('el médico solo cambia su propio horario', function () {
    agendaHorario($this->luis, 1, '08:00', '12:00');

    $this->actingAs($this->ana->usuario)
        ->put(route('medico.horarios.update'), datosHorarioSemanal([
            2 => [['09:00', '11:00']],
        ], 20))
        ->assertSessionHasNoErrors();

    expect($this->luis->horarios()->count())->toBe(1)
        ->and($this->luis->fresh()->duracion_cita)->toBe(30)
        ->and($this->ana->horarios()->count())->toBe(1);
});

test('solo el médico con perfil puede guardar su horario', function () {
    $datos = datosHorarioSemanal([1 => [['08:00', '12:00']]]);

    $this->actingAs(agendaUsuario(User::ROL_PACIENTE))
        ->put(route('medico.horarios.update'), $datos)
        ->assertForbidden();

    $this->actingAs(agendaUsuario(User::ROL_RECEPCIONISTA))
        ->put(route('medico.horarios.update'), $datos)
        ->assertForbidden();

    $this->actingAs(agendaAdmin())
        ->put(route('medico.horarios.update'), $datos)
        ->assertForbidden();

    // Un usuario con rol médico pero sin perfil en la tabla medicos.
    $this->actingAs(agendaUsuario(User::ROL_MEDICO))
        ->put(route('medico.horarios.update'), $datos)
        ->assertForbidden();
});

test('un invitado es enviado al inicio de sesión', function () {
    $this->put(route('medico.horarios.update'), [])
        ->assertRedirect(route('login'));
});
