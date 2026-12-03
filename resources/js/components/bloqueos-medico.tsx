import { Form } from '@inertiajs/react';
import { Ban, Pencil } from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import BloqueoController from '@/actions/App/Http/Controllers/Medico/BloqueoController';
import ConfirmarEliminar from '@/components/confirmar-eliminar';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type BloqueoAgenda = {
    id: number;
    inicia_en: string;
    termina_en: string;
    motivo: string | null;
};

type ValoresBloqueo = {
    inicia_en: string;
    termina_en: string;
    motivo: string;
};

// Recibe "2026-12-07T08:00" y devuelve "07/12/2026 08:00".
function formatearFechaHora(valor: string): string {
    const [fecha, hora] = valor.split('T');
    const [anio, mes, dia] = fecha.split('-');

    return `${dia}/${mes}/${anio} ${hora}`;
}

type FormularioProps = {
    idBase: string;
    accion: Pick<ComponentProps<typeof Form>, 'action' | 'method'>;
    valores: ValoresBloqueo;
    textoBoton: string;
    alExito?: () => void;
};

function FormularioBloqueo({
    idBase,
    accion,
    valores,
    textoBoton,
    alExito,
}: FormularioProps) {
    return (
        <Form
            {...accion}
            options={{ preserveScroll: true }}
            resetOnSuccess
            onSuccess={alExito}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor={`${idBase}-inicia`}>Desde</Label>
                            <Input
                                id={`${idBase}-inicia`}
                                type="datetime-local"
                                name="inicia_en"
                                defaultValue={valores.inicia_en}
                                required
                            />
                            <InputError message={errors.inicia_en} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor={`${idBase}-termina`}>Hasta</Label>
                            <Input
                                id={`${idBase}-termina`}
                                type="datetime-local"
                                name="termina_en"
                                defaultValue={valores.termina_en}
                                required
                            />
                            <InputError message={errors.termina_en} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor={`${idBase}-motivo`}>
                            Motivo (opcional)
                        </Label>
                        <Input
                            id={`${idBase}-motivo`}
                            name="motivo"
                            defaultValue={valores.motivo}
                            maxLength={255}
                            placeholder="Ej. Congreso, vacaciones, permiso…"
                        />
                        <InputError message={errors.motivo} />
                    </div>

                    <Button type="submit" disabled={processing}>
                        {textoBoton}
                    </Button>
                </>
            )}
        </Form>
    );
}

function EditarBloqueo({ bloqueo }: { bloqueo: BloqueoAgenda }) {
    const [abierto, setAbierto] = useState(false);

    return (
        <Dialog open={abierto} onOpenChange={setAbierto}>
            <DialogTrigger asChild>
                <Button variant="secondary" size="sm">
                    <Pencil size={14} />
                    Editar
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Editar bloqueo</DialogTitle>
                <DialogDescription>
                    Cambia las fechas o el motivo de este bloqueo.
                </DialogDescription>

                <FormularioBloqueo
                    idBase={`bloqueo-${bloqueo.id}`}
                    accion={BloqueoController.update.form(bloqueo.id)}
                    valores={{
                        inicia_en: bloqueo.inicia_en,
                        termina_en: bloqueo.termina_en,
                        motivo: bloqueo.motivo ?? '',
                    }}
                    textoBoton="Guardar cambios"
                    alExito={() => setAbierto(false)}
                />
            </DialogContent>
        </Dialog>
    );
}

type Props = {
    bloqueos: BloqueoAgenda[];
};

export default function BloqueosMedico({ bloqueos }: Props) {
    return (
        <div className="overflow-hidden rounded-xl border bg-card shadow-sm">
            <div className="border-b p-5">
                <h2 className="flex items-center gap-2 font-semibold">
                    <Ban size={18} />
                    Bloqueos de agenda
                </h2>
                <p className="text-sm text-muted-foreground">
                    Bloquea fechas u horas en las que no vas a atender
                    (vacaciones, congresos, permisos). Quitar un bloqueo no
                    modifica las citas que ya existen.
                </p>
            </div>

            <div className="border-b p-5">
                <h3 className="mb-3 text-sm font-medium">Nuevo bloqueo</h3>
                <FormularioBloqueo
                    idBase="nuevo-bloqueo"
                    accion={BloqueoController.store.form()}
                    valores={{ inicia_en: '', termina_en: '', motivo: '' }}
                    textoBoton="Crear bloqueo"
                />
            </div>

            <div className="p-5">
                <h3 className="mb-3 text-sm font-medium">
                    Bloqueos próximos ({bloqueos.length})
                </h3>

                {bloqueos.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No tienes bloqueos próximos.
                    </p>
                ) : (
                    <ul className="space-y-3">
                        {bloqueos.map((bloqueo) => (
                            <li
                                key={bloqueo.id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4"
                            >
                                <div>
                                    <p className="font-medium">
                                        {formatearFechaHora(bloqueo.inicia_en)}{' '}
                                        a{' '}
                                        {formatearFechaHora(bloqueo.termina_en)}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {bloqueo.motivo ?? 'Sin motivo'}
                                    </p>
                                </div>

                                <div className="flex gap-2">
                                    <EditarBloqueo bloqueo={bloqueo} />
                                    <ConfirmarEliminar
                                        titulo="¿Quitar el bloqueo?"
                                        descripcion={
                                            <>
                                                Se quitará el bloqueo del{' '}
                                                <strong>
                                                    {formatearFechaHora(
                                                        bloqueo.inicia_en,
                                                    )}
                                                </strong>{' '}
                                                al{' '}
                                                <strong>
                                                    {formatearFechaHora(
                                                        bloqueo.termina_en,
                                                    )}
                                                </strong>
                                                . Las citas que ya existen no se
                                                modifican.
                                            </>
                                        }
                                        accion={BloqueoController.destroy.form(
                                            bloqueo.id,
                                        )}
                                        textoBoton="Quitar"
                                        textoConfirmar="Quitar bloqueo"
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </div>
    );
}
