import { describe, expect, it } from 'vitest';
import { duracion, totalEnPalabras } from './tiempo';

describe('tiempo', () => {
    it('formatea duraciones cortas y largas', () => {
        expect(duracion(null)).toBe('—');
        expect(duracion(75)).toBe('1:15');
        expect(duracion(3725)).toBe('1:02:05');
    });

    it('resume totales en palabras', () => {
        expect(totalEnPalabras(40)).toBe('1 min');
        expect(totalEnPalabras(5400)).toBe('1 h 30 min');
    });
});
