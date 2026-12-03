<?php

use App\Models\Cita;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/Concerns/AgendaHelpers.php';

beforeEach(function () {
    $this->fecha = agendaLunes()->subWeeks(2)->setTime(9, 0);

    $this->ana = agendaMedico('Ana Morales', 30, 'Pediatría');
    $this->luis = agendaMedico('Luis Fuentes', 30, 'Cardiología');

    $this->carlos = agendaPaciente('Carlos Mejía');
    $this->lucia = agendaPaciente('Lucía Fernández');
    $this->marta = agendaPaciente('Marta Ríos');
});

test('el médico ve solo los pacientes que ya atendió', function () {
    // Atendido por Ana: debe aparecer.
    agendaCita($this->ana, $this->carlos, $this->fecha->copy(), Cita::ESTADO_ATENDIDA);
    // Cita pendiente de Ana: todavía no lo atendió, no aparece.
    agendaCita($this->ana, $this->lucia, $this->fecha->copy()->addDay(), Cita::ESTADO_PENDIENTE);
    // Atendido por otro médico: no es paciente de Ana.
    agendaCita($this->luis, $this->marta, $this->fecha->copy(), Cita::ESTADO_ATENDIDA);

    $this->actingAs($this->ana->usuario)
        ->get(route('mis-pacientes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('mis-pacientes/index')
            ->has('pacientes', 1)
            ->where('pacientes.0.id', $this->carlos->id)
            ->where('pacientes.0.nombre', 'Carlos Mejía')
        );
});

test('muestra la edad, la última consulta y el total de consultas', function () {
    agendaCita($this->ana, $this->carlos, $this->fecha->copy(), Cita::ESTADO_ATENDIDA);
    $ultima = agendaCita($this->ana, $this->carlos, $this->fecha->copy()->addDays(3), Cita::ESTADO_ATENDIDA);
    // Una consulta de otro médico no cuenta en el total de Ana.
    agendaCita($this->luis, $this->carlos, $this->fecha->copy()->addDays(5), Cita::ESTADO_ATENDIDA);

    $this->actingAs($this->ana->usuario)
        ->get(route('mis-pacientes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('pacientes', 1)
            ->where('pacientes.0.total_consultas', 2)
            ->where('pacientes.0.ultima_consulta', $ultima->inicia_en->toDateString())
            ->where('pacientes.0.edad', $this->carlos->fecha_nacimiento->age)
        );
});

test('el médico puede buscar a sus pacientes por nombre', function () {
    agendaCita($this->ana, $this->carlos, $this->fecha->copy(), Cita::ESTADO_ATENDIDA);
    agendaCita($this->ana, $this->lucia, $this->fecha->copy()->addDay(), Cita::ESTADO_ATENDIDA);

    $this->actingAs($this->ana->usuario)
        ->get(route('mis-pacientes.index', ['buscar' => 'Lucía']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('pacientes', 1)
            ->where('pacientes.0.nombre', 'Lucía Fernández')
            ->where('filtros.buscar', 'Lucía')
        );
});

test('la búsqueda no muestra pacientes de otro médico', function () {
    agendaCita($this->luis, $this->marta, $this->fecha->copy(), Cita::ESTADO_ATENDIDA);

    $this->actingAs($this->ana->usuario)
        ->get(route('mis-pacientes.index', ['buscar' => 'Marta']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('pacientes', 0));
});

test('un usuario médico sin perfil ve la lista vacía', function () {
    $sinPerfil = agendaUsuario(User::ROL_MEDICO);

    $this->actingAs($sinPerfil)
        ->get(route('mis-pacientes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('mis-pacientes/index')
            ->has('pacientes', 0)
        );
});

test('solo el médico puede entrar a mis pacientes', function () {
    $this->actingAs(agendaUsuario(User::ROL_PACIENTE))
        ->get(route('mis-pacientes.index'))
        ->assertForbidden();

    $this->actingAs(agendaUsuario(User::ROL_RECEPCIONISTA))
        ->get(route('mis-pacientes.index'))
        ->assertForbidden();

    $this->actingAs(agendaAdmin())
        ->get(route('mis-pacientes.index'))
        ->assertForbidden();
});

test('un invitado es enviado al inicio de sesión', function () {
    $this->get(route('mis-pacientes.index'))
        ->assertRedirect(route('login'));
});
