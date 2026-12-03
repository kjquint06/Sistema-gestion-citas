import { Head, Link, router } from '@inertiajs/react';
import { Eye, Search, Users } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { show as expedienteMedico } from '@/routes/expediente-medico';
import { index as misPacientes } from '@/routes/mis-pacientes';

type Paciente = {
    id: number;
    nombre: string;
    documento: string | null;
    edad: number | null;
    ultima_consulta: string | null;
    total_consultas: number;
};

type Props = {
    pacientes: Paciente[];
    filtros: { buscar: string };
};

function formatearFecha(fecha: string | null): string {
    if (fecha === null) {
        return '-';
    }

    const [anio, mes, dia] = fecha.split('-').map(Number);

    return new Date(anio, mes - 1, dia).toLocaleDateString('es', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

export default function MisPacientesIndex({ pacientes, filtros }: Props) {
    const [buscar, setBuscar] = useState(filtros.buscar);

    function enviarBusqueda(evento: FormEvent) {
        evento.preventDefault();
        router.get(
            misPacientes.url(),
            buscar.trim() === '' ? {} : { buscar: buscar.trim() },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Mis pacientes" />

            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-center gap-3">
                    <div className="rounded-xl bg-teal-100 p-3 text-teal-700">
                        <Users size={25} />
                    </div>
                    <div>
                        <h1 className="text-2xl font-bold">Mis pacientes</h1>
                        <p className="text-sm text-muted-foreground">
                            Pacientes que ya atendiste, con su historial de
                            consultas.
                        </p>
                    </div>
                </div>

                <form
                    onSubmit={enviarBusqueda}
                    className="flex max-w-md items-center gap-2"
                    role="search"
                >
                    <Input
                        name="buscar"
                        value={buscar}
                        onChange={(e) => setBuscar(e.target.value)}
                        placeholder="Buscar por nombre o documento…"
                        aria-label="Buscar paciente por nombre o documento"
                    />
                    <Button type="submit" variant="secondary">
                        <Search size={16} />
                        Buscar
                    </Button>
                </form>

                <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
                    <div className="border-b p-5">
                        <h2 className="font-semibold">
                            Pacientes atendidos ({pacientes.length})
                        </h2>
                    </div>

                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    <th className="p-4 font-medium">Nombre</th>
                                    <th className="p-4 font-medium">Edad</th>
                                    <th className="p-4 font-medium">
                                        Última consulta
                                    </th>
                                    <th className="p-4 font-medium">
                                        Total de consultas
                                    </th>
                                    <th className="p-4 text-right font-medium">
                                        Acciones
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {pacientes.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={5}
                                            className="p-6 text-center text-muted-foreground"
                                        >
                                            {filtros.buscar
                                                ? `No hay pacientes que coincidan con "${filtros.buscar}".`
                                                : 'Todavía no has atendido pacientes.'}
                                        </td>
                                    </tr>
                                ) : (
                                    pacientes.map((paciente) => (
                                        <tr
                                            key={paciente.id}
                                            className="border-t transition-colors hover:bg-muted/30"
                                        >
                                            <td className="p-4 font-medium">
                                                {paciente.nombre}
                                            </td>
                                            <td className="p-4">
                                                {paciente.edad !== null
                                                    ? `${paciente.edad} años`
                                                    : '-'}
                                            </td>
                                            <td className="p-4">
                                                {formatearFecha(
                                                    paciente.ultima_consulta,
                                                )}
                                            </td>
                                            <td className="p-4">
                                                {paciente.total_consultas}
                                            </td>
                                            <td className="p-4">
                                                <div className="flex justify-end">
                                                    <Button
                                                        variant="secondary"
                                                        size="sm"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={expedienteMedico(
                                                                paciente.id,
                                                            )}
                                                        >
                                                            <Eye size={14} />
                                                            Ver expediente
                                                        </Link>
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </>
    );
}

MisPacientesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Mis pacientes',
            href: misPacientes(),
        },
    ],
};
