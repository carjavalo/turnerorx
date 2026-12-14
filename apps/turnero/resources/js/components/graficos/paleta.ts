/**
 * Paleta categórica de los gráficos (identidad de cada serie o porción).
 *
 * Validada con el validador de la skill dataviz (modo claro, superficie blanca): banda de
 * luminosidad, croma, separación para daltonismo (peor par vecino ΔE 10.1) y visión normal
 * (25.8) pasan. Naranja, amarillo y rosa quedan bajo 3:1 de contraste sobre blanco, por eso
 * cada gráfico que los usa escribe los valores al lado (leyenda con cifras o tabla).
 *
 * El orden es fijo: la porción n siempre tiene el color n. Más de 6 se agrupan en «Otros».
 */
export const PALETA = ['#1f6fd1', '#f47230', '#00a383', '#f2a600', '#6a4ce2', '#ee7fac'] as const;

/** Gris para «Otros» y lo que no es una categoría propia. */
export const GRIS_OTROS = '#98a6b8';

export function colorSerie(indice: number): string {
    return PALETA[indice % PALETA.length] ?? GRIS_OTROS;
}
