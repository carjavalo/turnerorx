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

/** Duración en palabras para cifras grandes: 741 → «12 min 21 s»; 3900 → «1 h 5 min». */
export function duracionEnPalabras(segundos: number | null): string {
    if (segundos === null) {
        return '—';
    }
    if (segundos < 60) {
        return `${segundos} s`;
    }
    const minutos = Math.floor(segundos / 60);
    if (minutos >= 60) {
        return `${Math.floor(minutos / 60)} h ${minutos % 60} min`;
    }
    return segundos % 60 === 0 ? `${minutos} min` : `${minutos} min ${segundos % 60} s`;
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
