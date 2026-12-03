{{-- Estilos comunes de las declaraciones y el certificado (dompdf). --}}
<style>
    @page { margin: 40px 52px; }
    * { box-sizing: border-box; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #000; line-height: 1.55; }
    table { width: 100%; border-collapse: collapse; }
    .cab td { border: none; vertical-align: middle; }
    .titulo { font-size: 12.5px; font-weight: bold; text-align: center; line-height: 1.35; }
    .c { text-align: center; }
    .b { font-weight: bold; }
    .lin { border-bottom: 1px solid #000; padding: 0 6px; font-weight: bold; }
    .fecha { text-align: right; margin-top: 4px; }
    .firmas td { border: none; text-align: center; vertical-align: top; padding: 0 14px; }
    .linea-firma { border-top: 1px solid #000; margin-top: 70px; padding-top: 3px; font-size: 9.5px; }
    .campo { font-size: 9px; text-align: left; margin-top: 8px; }
    .tabla td, .tabla th { border: 1px solid #000; padding: 2px 5px; font-size: 8.5px; vertical-align: middle; }
    .tabla .sec { background: #e8e8e8; font-weight: bold; }
    .tabla .lbl { white-space: nowrap; }
    /* La altura va en las celdas (dompdf la ignora en la fila): así las filas vacías no se aplastan. */
    .tabla .fila td { height: 15px; }
</style>
