/** Formatos de tiempo compartidos (es-CO). */

/** 75 → «1:15»; null → «—». */
export function duracion(segundos: number | null): string {
    if (segundos === null) {
        return '—';
    }
    const h = Math.floor(segundos / 3600);
    const m = Math.floor((segundos % 3600) / 60);
    const s = String(segundos % 60).padStart(2, '0');

    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
}

/** Suma larga en palabras: 5400 → «1 h 30 min». */
export function totalEnPalabras(segundos: number): string {
    const minutos = Math.round(segundos / 60);
    if (minutos < 60) {
        return `${minutos} min`;
    }

    return `${Math.floor(minutos / 60)} h ${minutos % 60} min`;
}

export function hora(iso: string | null): string {
    return iso ? new Date(iso).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : '';
}

export function fechaCorta(iso: string): string {
    const fecha = new Date(iso);
    const hoy = new Date();

    return fecha.toDateString() === hoy.toDateString()
        ? hora(iso)
        : fecha.toLocaleDateString('es-CO', { day: 'numeric', month: 'short' }) + ' ' + hora(iso);
}
