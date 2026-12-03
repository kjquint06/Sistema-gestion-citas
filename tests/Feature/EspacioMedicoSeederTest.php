<?php

use App\Models\Cita;
use App\Models\User;
use Database\Seeders\EspacioMedicoSeeder;
use Database\Seeders\MedicoSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(MedicoSeeder::class);
    $this->seed(EspacioMedicoSeeder::class);

    $this->usuario = User::where('email', 'medico@clinica.test')->firstOrFail();
    $this->medico = $this->usuario->medico;
});

test('el seeder crea el horario, los bloqueos y las citas del médico de prueba', function () {
    expect($this->medico->horarios()->count())->toBe(10)
        ->and($this->medico->bloqueos()->count())->toBe(2)
        ->and($this->medico->citas()->where('estado', Cita::ESTADO_ATENDIDA)->count())->toBe(5)
        ->and($this->medico->citas()->where('estado', Cita::ESTADO_PENDIENTE)->count())->toBe(1);
});

test('Mis pacientes muestra solo a los pacientes ya atendidos', function () {
    $this->actingAs($this->usuario)
        ->get(route('mis-pacientes.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('pacientes', 2)
            ->where('pacientes.0.nombre', 'Marta Ríos')
            ->where('pacientes.0.total_consultas', 3)
            ->where('pacientes.1.nombre', 'Pedro Castillo')
            ->where('pacientes.1.total_consultas', 2)
        );
});

test('Mis horarios muestra el horario y los bloqueos del seeder', function () {
    $this->actingAs($this->usuario)
        ->get(route('medico.horarios.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dias.0.activo', true)
            ->has('dias.0.intervalos', 2)
            ->where('dias.5.activo', false)
            ->has('bloqueos', 2)
        );
});

test('correr el seeder otra vez no duplica nada', function () {
    $this->seed(EspacioMedicoSeeder::class);

    expect($this->medico->horarios()->count())->toBe(10)
        ->and($this->medico->bloqueos()->count())->toBe(2)
        ->and($this->medico->citas()->count())->toBe(6);
});
