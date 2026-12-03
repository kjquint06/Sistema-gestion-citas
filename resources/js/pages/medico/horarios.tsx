import { Head, useForm } from '@inertiajs/react';
import { Clock, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import BloqueosMedico from '@/components/bloqueos-medico';
import type { BloqueoAgenda } from '@/components/bloqueos-medico';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, update } from '@/routes/medico/horarios';

type Intervalo = {
    hora_inicio: string;
    hora_fin: string;
};

type Dia = {
    dia_semana: number;
    nombre: string;
    activo: boolean;
    intervalos: Intervalo[];
};

type Props = {
    dias: Dia[];
    duracion_cita: number;
    duraciones: number[];
    bloqueos: BloqueoAgenda[];
};

const claseSelect =
    'flex h-9 w-full max-w-xs rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 [&>option]:bg-background [&>option]:text-foreground';

export default function MisHorarios({
    dias,
    duracion_cita,
    duraciones,
    bloqueos,
}: Props) {
    const { data, setData, put, transform, processing, errors } = useForm({
        duracion_cita,
        dias,
    });

    const errores = errors as Record<string, string | undefined>;

    function cambiarDia(posicion: number, cambios: Partial<Dia>) {
        setData(
            'dias',
            data.dias.map((dia, i) =>
                i === posicion ? { ...dia, ...cambios } : dia,
            ),
        );
    }

    function activarDia(posicion: number, activo: boolean) {
        const dia = data.dias[posicion];

        cambiarDia(posicion, {
            activo,
            intervalos:
                activo && dia.intervalos.length === 0
                    ? [{ hora_inicio: '08:00', hora_fin: '12:00' }]
                    : dia.intervalos,
        });
    }

    function cambiarIntervalo(
        posicion: number,
        indice: number,
        cambios: Partial<Intervalo>,
    ) {
        cambiarDia(posicion, {
            intervalos: data.dias[posicion].intervalos.map((intervalo, i) =>
                i === indice ? { ...intervalo, ...cambios } : intervalo,
            ),
        });
    }

    function agregarIntervalo(posicion: number) {
        const dia = data.dias[posicion];

        cambiarDia(posicion, {
            intervalos: [
                ...dia.intervalos,
                dia.intervalos.length === 0
                    ? { hora_inicio: '08:00', hora_fin: '12:00' }
                    : { hora_inicio: '14:00', hora_fin: '17:00' },
            ],
        });
    }

    function quitarIntervalo(posicion: number, indice: number) {
        const restantes = data.dias[posicion].intervalos.filter(
            (_, i) => i !== indice,
        );

        // Si no queda ningún intervalo, el día deja de estar activo.
        cambiarDia(posicion, {
            intervalos: restantes,
            activo: restantes.length > 0,
        });
    }

    function guardar(evento: FormEvent) {
        evento.preventDefault();

        // Un día desactivado se envía sin intervalos.
        transform((valores) => ({
            ...valores,
            dias: valores.dias.map((dia) =>
                dia.activo ? dia : { ...dia, intervalos: [] },
            ),
        }));

        put(update.url(), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Mis horarios" />

            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex items-center gap-3">
                    <div className="rounded-xl bg-teal-100 p-3 text-teal-700">
                        <Clock size={25} />
                    </div>
                    <div>
                        <h1 className="text-2xl font-bold">Mis horarios</h1>
                        <p className="text-sm text-muted-foreground">
                            Define tu horario semanal, la duración de tu
                            consulta y los bloqueos de tu agenda.
                        </p>
                    </div>
                </div>

                <form onSubmit={guardar} className="space-y-6">
                    <div className="rounded-xl border bg-card p-5 shadow-sm">
                        <div className="grid gap-2">
                            <Label htmlFor="duracion_cita">
                                Duración estándar de la consulta
                            </Label>
                            <select
                                id="duracion_cita"
                                value={data.duracion_cita}
                                onChange={(e) =>
                                    setData(
                                        'duracion_cita',
                                        Number(e.target.value),
                                    )
                                }
                                className={claseSelect}
                            >
                                {duraciones.map((minutos) => (
                                    <option key={minutos} value={minutos}>
                                        {minutos} minutos
                                    </option>
                                ))}
                            </select>
                            <InputError message={errores.duracion_cita} />
                        </div>
                    </div>

                    <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
                        <div className="border-b p-5">
                            <h2 className="font-semibold">Horario semanal</h2>
                            <p className="text-sm text-muted-foreground">
                                Activa los días que atiendes y define sus
                                intervalos. Los intervalos de un mismo día no
                                pueden cruzarse.
                            </p>
                        </div>

                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted/50">
                                    <tr>
                                        <th className="p-4 font-medium">Día</th>
                                        <th className="p-4 font-medium">
                                            Atiende
                                        </th>
                                        <th className="p-4 font-medium">
                                            Intervalos
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.dias.map((dia, posicion) => (
                                        <tr
                                            key={dia.dia_semana}
                                            className="border-t align-top"
                                        >
                                            <td className="p-4 font-medium">
                                                {dia.nombre}
                                            </td>
                                            <td className="p-4">
                                                <Checkbox
                                                    checked={dia.activo}
                                                    onCheckedChange={(valor) =>
                                                        activarDia(
                                                            posicion,
                                                            valor === true,
                                                        )
                                                    }
                                                    aria-label={`Atiende el ${dia.nombre}`}
                                                />
                                            </td>
                                            <td className="p-4">
                                                {dia.activo ? (
                                                    <div className="space-y-2">
                                                        {dia.intervalos.map(
                                                            (
                                                                intervalo,
                                                                indice,
                                                            ) => {
                                                                const base = `dias.${posicion}.intervalos.${indice}`;

                                                                return (
                                                                    <div
                                                                        key={
                                                                            indice
                                                                        }
                                                                        className="space-y-1"
                                                                    >
                                                                        <div className="flex flex-wrap items-center gap-2">
                                                                            <Input
                                                                                type="time"
                                                                                aria-label={`Hora de inicio del intervalo ${indice + 1} del ${dia.nombre}`}
                                                                                value={
                                                                                    intervalo.hora_inicio
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    cambiarIntervalo(
                                                                                        posicion,
                                                                                        indice,
                                                                                        {
                                                                                            hora_inicio:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                                className="w-32"
                                                                            />
                                                                            <span className="text-muted-foreground">
                                                                                a
                                                                            </span>
                                                                            <Input
                                                                                type="time"
                                                                                aria-label={`Hora de fin del intervalo ${indice + 1} del ${dia.nombre}`}
                                                                                value={
                                                                                    intervalo.hora_fin
                                                                                }
                                                                                onChange={(
                                                                                    e,
                                                                                ) =>
                                                                                    cambiarIntervalo(
                                                                                        posicion,
                                                                                        indice,
                                                                                        {
                                                                                            hora_fin:
                                                                                                e
                                                                                                    .target
                                                                                                    .value,
                                                                                        },
                                                                                    )
                                                                                }
                                                                                className="w-32"
                                                                            />
                                                                            <Button
                                                                                type="button"
                                                                                variant="ghost"
                                                                                size="sm"
                                                                                onClick={() =>
                                                                                    quitarIntervalo(
                                                                                        posicion,
                                                                                        indice,
                                                                                    )
                                                                                }
                                                                                aria-label={`Quitar el intervalo ${indice + 1} del ${dia.nombre}`}
                                                                            >
                                                                                <Trash2
                                                                                    size={
                                                                                        14
                                                                                    }
                                                                                />
                                                                            </Button>
                                                                        </div>
                                                                        <InputError
                                                                            message={
                                                                                errores[
                                                                                    `${base}.hora_inicio`
                                                                                ] ??
                                                                                errores[
                                                                                    `${base}.hora_fin`
                                                                                ]
                                                                            }
                                                                        />
                                                                    </div>
                                                                );
                                                            },
                                                        )}

                                                        <InputError
                                                            message={
                                                                errores[
                                                                    `dias.${posicion}.intervalos`
                                                                ]
                                                            }
                                                        />

                                                        <Button
                                                            type="button"
                                                            variant="secondary"
                                                            size="sm"
                                                            onClick={() =>
                                                                agregarIntervalo(
                                                                    posicion,
                                                                )
                                                            }
                                                        >
                                                            <Plus size={14} />
                                                            Agregar intervalo
                                                        </Button>
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        No atiende
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <InputError message={errores.dias} />

                    <Button type="submit" disabled={processing}>
                        Guardar horario
                    </Button>
                </form>

                <BloqueosMedico bloqueos={bloqueos} />
            </div>
        </>
    );
}

MisHorarios.layout = {
    breadcrumbs: [{ title: 'Mis horarios', href: index() }],
};
