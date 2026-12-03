<?php

use App\Models\Bloqueo;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Concerns/AgendaHelpers.php';

beforeEach(function () {
    $this->lunes = agendaLunes();

    $this->ana = agendaMedico('Ana Morales', 30, 'Pediatría');
    $this->luis = agendaMedico('Luis Fuentes', 30, 'Cardiología');
});

test('el médico ve su horario semanal con sus intervalos', function () {
    agendaHorario($this->ana, 1, '14:00', '17:00');
    agendaHorario($this->ana, 1, '08:00', '12:00');
    // Horario de otro médico: no debe aparecer.
    agendaHorario($this->luis, 2, '08:00', '12:00');

    $this->actingAs($this->ana->usuario)
        ->get(route('medico.horarios.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medico/horarios')
            ->has('dias', 7)
            ->where('dias.0.dia_semana', 1)
            ->where('dias.0.nombre', 'Lunes')
            ->where('dias.0.activo', true)
            ->has('dias.0.intervalos', 2)
            ->where('dias.0.intervalos.0.hora_inicio', '08:00')
            ->where('dias.0.intervalos.0.hora_fin', '12:00')
            ->where('dias.0.intervalos.1.hora_inicio', '14:00')
            ->where('dias.1.nombre', 'Martes')
            ->where('dias.1.activo', false)
            ->has('dias.1.intervalos', 0)
        );
});

test('trae la duración de la consulta y las duraciones disponibles', function () {
    $this->actingAs($this->ana->usuario)
        ->get(route('medico.horarios.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('duracion_cita', 30)
            ->where('duraciones', [15, 20, 30, 40, 45, 60])
        );
});

test('una duración que no está en la lista se agrega a las opciones', function () {
    $medico = agendaMedico('Marta Ríos', 25, 'Medicina General');

    $this->actingAs($medico->usuario)
        ->get(route('medico.horarios.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('duracion_cita', 25)
            ->where('duraciones', [15, 20, 25, 30, 40, 45, 60])
        );
});

test('solo se listan los bloqueos próximos del médico', function () {
    Bloqueo::create([
        'medico_id' => $this->ana->id,
        'inicia_en' => $this->lunes->copy()->setTime(8, 0),
        'termina_en' => $this->lunes->copy()->setTime(12, 0),
        'motivo' => 'Congreso',
    ]);
    // Ya terminó: no aparece.
    Bloqueo::create([
        'medico_id' => $this->ana->id,
        'inicia_en' => now()->subDays(3),
        'termina_en' => now()->subDays(2),
        'motivo' => 'Pasado',
    ]);
    // De otro médico: no aparece.
    Bloqueo::create([
        'medico_id' => $this->luis->id,
        'inicia_en' => $this->lunes->copy()->setTime(8, 0),
        'termina_en' => $this->lunes->copy()->setTime(12, 0),
        'motivo' => 'De Luis',
    ]);

    $this->actingAs($this->ana->usuario)
        ->get(route('medico.horarios.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('bloqueos', 1)
            ->where('bloqueos.0.motivo', 'Congreso')
            ->where('bloqueos.0.inicia_en', $this->lunes->copy()->setTime(8, 0)->format('Y-m-d\TH:i'))
            ->where('bloqueos.0.termina_en', $this->lunes->copy()->setTime(12, 0)->format('Y-m-d\TH:i'))
        );
});

test('solo el médico con perfil puede abrir Mis horarios', function () {
    foreach ([
        agendaUsuario(User::ROL_PACIENTE),
        agendaUsuario(User::ROL_RECEPCIONISTA),
        agendaAdmin(),
        agendaUsuario(User::ROL_MEDICO), // médico sin perfil
    ] as $usuario) {
        $this->actingAs($usuario)
            ->get(route('medico.horarios.index'))
            ->assertForbidden();
    }
});

test('un invitado es enviado al inicio de sesión', function () {
    $this->get(route('medico.horarios.index'))
        ->assertRedirect(route('login'));
});
