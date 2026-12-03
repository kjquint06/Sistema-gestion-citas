<?php

use App\Http\Controllers\AgendaController;
use App\Http\Controllers\CitaController;
use App\Http\Controllers\ConsultaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EspecialidadController;
use App\Http\Controllers\ExpedienteController;
use App\Http\Controllers\HorarioController;
use App\Http\Controllers\Medico\BloqueoController;
use App\Http\Controllers\Medico\ExpedienteMedicoController;
use App\Http\Controllers\Medico\HorarioMedicoController;
use App\Http\Controllers\Medico\MisPacientesController;
use App\Http\Controllers\MedicoController;
use App\Http\Controllers\Paciente\MiExpedienteController;
use App\Http\Controllers\PacienteController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\UsuarioController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    // Resumen: todos los roles
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Agenda: todos los roles (el paciente ve solo sus citas)
    Route::get('agenda', [AgendaController::class, 'index'])->name('agenda.index');
    Route::middleware('rol:'.User::ROL_PACIENTE)->group(function () {
        Route::get('mis-citas/crear', [CitaController::class, 'crearPaciente'])
            ->name('mis-citas.crear');

        Route::post('mis-citas', [CitaController::class, 'guardarPaciente'])
            ->name('mis-citas.guardar');

        Route::get('mis-citas/{cita}/reprogramar', [CitaController::class, 'reprogramarPaciente'])
            ->name('mis-citas.reprogramar');

        Route::put('mis-citas/{cita}', [CitaController::class, 'actualizarPaciente'])
            ->name('mis-citas.actualizar');

        Route::patch('mis-citas/{cita}/cancelar', [CitaController::class, 'cancelarPaciente'])
            ->name('mis-citas.cancelar');

        Route::get('mis-citas/disponibilidad', [CitaController::class, 'disponibilidadPaciente'])
            ->name('mis-citas.disponibilidad');

        Route::get('mi-expediente', [MiExpedienteController::class, 'index'])
            ->name('mi-expediente.index');
    });

    // Espacio del médico: solo el médico (rutas base, otros issues las completan)
    Route::middleware('rol:'.User::ROL_MEDICO)->group(function () {
        Route::get('consultas', [ConsultaController::class, 'index'])->name('consultas.index');
        Route::get('consultas/{cita}', [ConsultaController::class, 'show'])->name('consultas.show');
        Route::patch('consultas/{cita}/iniciar', [ConsultaController::class, 'iniciar'])->name('consultas.iniciar');
        Route::post('consultas/{cita}', [ConsultaController::class, 'guardar'])->name('consultas.guardar');
        Route::get('mis-pacientes', [MisPacientesController::class, 'index'])->name('mis-pacientes.index');
        Route::get('medico/expedientes/{paciente}', [ExpedienteMedicoController::class, 'show'])->name('expediente-medico.show');

        // Mis horarios: horario semanal, duración de la consulta y bloqueos de agenda.
        // Llevan prefijo "medico." porque horarios.* ya lo usa el administrador.
        Route::get('mis-horarios', [HorarioMedicoController::class, 'index'])->name('medico.horarios.index');
        Route::put('mis-horarios', [HorarioMedicoController::class, 'update'])->name('medico.horarios.update');
        Route::post('mis-horarios/bloqueos', [BloqueoController::class, 'store'])->name('medico.bloqueos.store');
        Route::put('mis-horarios/bloqueos/{bloqueo}', [BloqueoController::class, 'update'])->name('medico.bloqueos.update');
        Route::delete('mis-horarios/bloqueos/{bloqueo}', [BloqueoController::class, 'destroy'])->name('medico.bloqueos.destroy');
    });

    // Pacientes: personal de la clínica
    Route::middleware('rol:'.User::ROL_MEDICO.','.User::ROL_RECEPCIONISTA.','.User::ROL_ADMIN)->group(function () {
        Route::get('pacientes', [PacienteController::class, 'index'])->name('pacientes.index');

    });

    // Gestión de pacientes: recepcionista y administrador
    Route::middleware('rol:'.User::ROL_RECEPCIONISTA.','.User::ROL_ADMIN)->group(function () {
        Route::resource('pacientes', PacienteController::class)
            ->parameters(['pacientes' => 'paciente'])
            ->except('index');
    });

    // Expedientes: médico y paciente (el paciente ve solo el suyo)
    Route::middleware('rol:'.User::ROL_MEDICO.','.User::ROL_PACIENTE.','.User::ROL_ADMIN)->group(function () {
        Route::get('expedientes', [ExpedienteController::class, 'index'])->name('expedientes.index');
        Route::get('expedientes/{paciente}', [ExpedienteController::class, 'show'])->name('expedientes.show');
    });

    // Disponibilidad (horarios): médico y administrador
    Route::middleware('rol:'.User::ROL_MEDICO.','.User::ROL_ADMIN)->group(function () {
        Route::get('disponibilidad', [MedicoController::class, 'disponibilidad'])->name('disponibilidad.index');
    });
    // Citas en la agenda: recepción y administrador
    Route::middleware('rol:'.User::ROL_RECEPCIONISTA.','.User::ROL_ADMIN)->group(function () {
        Route::get('citas/disponibilidad', [CitaController::class, 'disponibilidadPaciente'])
    ->name('citas.disponibilidad');
        Route::get('citas/create', [CitaController::class, 'create'])->name('citas.create');
        Route::post('citas', [CitaController::class, 'store'])->name('citas.store');
        Route::get('citas/{cita}/edit', [CitaController::class, 'edit'])->name('citas.edit');
        Route::put('citas/{cita}', [CitaController::class, 'update'])->name('citas.update');
        Route::patch('citas/{cita}/confirmar', [CitaController::class, 'confirmar'])->name('citas.confirmar');
        Route::patch('citas/{cita}/llegada', [CitaController::class, 'registrarLlegada'])->name('citas.llegada');
        
    });
    // Médicos, especialidades, horarios y citas: solo administrador
    Route::middleware('rol:'.User::ROL_ADMIN)->group(function () {
        Route::resource('medicos', MedicoController::class)
            ->parameters(['medicos' => 'medico'])
            ->except('show');
        Route::resource('especialidades', EspecialidadController::class)
            ->parameters(['especialidades' => 'especialidad'])
            ->except('show');
        Route::resource('horarios', HorarioController::class)
            ->parameters(['horarios' => 'horario'])
            ->except('show');

        // El listado de citas es la agenda (agenda.index)
        Route::resource('citas', CitaController::class)
            ->parameters(['citas' => 'cita'])
            ->except(['index', 'show', 'edit', 'update', 'create', 'store']);
        Route::patch('citas/{cita}/cancelar', [CitaController::class, 'cancelar'])->name('citas.cancelar');
    });

    // Usuarios: solo administrador (crear, editar y eliminar cuentas)
    Route::middleware('rol:'.User::ROL_ADMIN)->group(function () {
        Route::resource('usuarios', UsuarioController::class)
            ->except(['show'])
            ->parameters(['usuarios' => 'usuario']);
    });

    // Reportes: personal de la clínica
    Route::middleware('rol:'.User::ROL_MEDICO.','.User::ROL_RECEPCIONISTA.','.User::ROL_ADMIN)->group(function () {
        Route::get('reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('reportes/pdf', [ReporteController::class, 'pdf'])->name('reportes.pdf');
    });
});

require __DIR__.'/settings.php';
