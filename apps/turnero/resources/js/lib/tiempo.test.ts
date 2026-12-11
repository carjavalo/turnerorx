import { describe, expect, it } from 'vitest';
import { duracion, duracionEnPalabras, totalEnPalabras } from './tiempo';

describe('tiempo', () => {
    it('formatea duraciones cortas y largas', () => {
        expect(duracion(null)).toBe('—');
        expect(duracion(75)).toBe('1:15');
        expect(duracion(3725)).toBe('1:02:05');
    });

    it('escribe duraciones en palabras para las cifras grandes', () => {
        expect(duracionEnPalabras(null)).toBe('—');
        expect(duracionEnPalabras(45)).toBe('45 s');
        expect(duracionEnPalabras(741)).toBe('12 min 21 s');
        expect(duracionEnPalabras(600)).toBe('10 min');
        expect(duracionEnPalabras(3900)).toBe('1 h 5 min');
    });

    it('resume totales en palabras', () => {
        expect(totalEnPalabras(40)).toBe('1 min');
        expect(totalEnPalabras(5400)).toBe('1 h 30 min');
    });
});
