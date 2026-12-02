<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * CM-1: catálogo de materiales (hoja CATALOGO, bloque de materiales,
 * filas 5-161 del Excel). Guarda solo las columnas azules (editables a
 * mano); el resto (ingresos, salidas, stock actual, precio vigente,
 * alerta de precio, estado) son fórmulas en el Excel y se calculan aquí
 * como accessors, no como columnas — así nunca quedan desactualizados.
 * Excepción: el precio de venta (sin/con IGV) SÍ se guarda, y se mantiene
 * al día solo (ver booted()).
 *
 * IMPORTANTE (roadmap, ver docs/modulos/control-materiales.md): estos
 * accessors se completan por partes a medida que avanzan los submódulos
 * que alimentan el kardex:
 *   - ingresos()/ultimoPrecioIngresos()/alertaPrecio() -> CM-3 (tabla
 *                        `ingresos`) — ✅ implementado el 18/09/2026.
 *   - salidas()       -> CM-4 (cotizaciones y vales, tabla
 *                        `cotizacion_detalles`) + devoluciones de CM-6
 *                        (tabla `ejecutados`). Lógica de la rev 03 del
 *                        Excel: el vale descuenta al emitirse.
 * Hasta que esas tablas existan, estos métodos devuelven el valor base
 * (stock_inicial) sin tocar nada que todavía no existe.
 */
class Material extends Model
{
    use Auditable;

    protected string $auditModuloNombre = 'Material';

    // Calculados automáticamente: no son acciones de nadie.
    protected array $auditExcluir = ['precio_venta_sin_igv', 'precio_venta_con_igv'];

    use HasFactory;
    use SoftDeletes;

    protected $table = 'materiales';

    /**
     * Serie fija del correlativo interno (ver siguienteCorrelativo()).
     */
    public const SERIE = 'MAT';

    protected $fillable = [
        'codigo',
        'serie',
        'correlativo',
        'descripcion',
        'unidad',
        'precio_base',
        'margen_pct',
        'stock_inicial',
        'stock_minimo',
        'factor_metros_por_unidad',
    ];

    protected $casts = [
        'precio_base' => 'float',
        'margen_pct' => 'float',
        'precio_venta_sin_igv' => 'float',
        'precio_venta_con_igv' => 'float',
        'stock_inicial' => 'float',
        'stock_minimo' => 'float',
        'factor_metros_por_unidad' => 'float',
    ];

    /**
     * precio_venta_sin_igv / precio_venta_con_igv se guardan en la tabla
     * (no son fillable: nadie los escribe a mano). Se recalculan cada vez
     * que se guarda el material; Ingreso y ParametroControlMaterial llaman a
     * recalcularPreciosVenta() cuando cambian lo que alimenta el cálculo.
     */
    protected static function booted(): void
    {
        static::saving(fn (Material $material) => $material->llenarPreciosVenta());
    }

    public function recalcularPreciosVenta(): void
    {
        $this->llenarPreciosVenta();
        $this->saveQuietly();
    }

    private function llenarPreciosVenta(): void
    {
        $this->precio_venta_sin_igv = $this->precioVentaSinIgv();
        $this->precio_venta_con_igv = $this->precioVentaConIgv();
    }

    /**
     * Correlativo interno estable de 8 dígitos (serie MAT + 00000001,
     * 00000002...), aparte de `codigo` (que el staff escribe a mano y
     * puede repetir estilo o quedar vacío de un patrón). Mismo criterio
     * que Herramienta::siguienteCorrelativo(): se asigna una sola vez, al
     * crear. MAX() sobre el string funciona bien porque todos los
     * correlativos tienen el mismo ancho (8, con ceros a la izquierda).
     */
    public static function siguienteCorrelativo(): string
    {
        $max = static::withTrashed()->where('serie', self::SERIE)->max('correlativo');

        return str_pad((string) ((int) $max + 1), 8, '0', STR_PAD_LEFT);
    }

    /**
     * Relación con el kardex de entradas (CM-3). Nombre distinto del
     * accessor ingresos() (que devuelve el TOTAL, como CATALOGO!J) para no
     * chocar con él.
     */
    public function ingresosMovimientos(): HasMany
    {
        return $this->hasMany(Ingreso::class);
    }

    /**
     * CATALOGO!J — total ingresado, suma de `ingresos.cantidad` (CM-3).
     */
    public function ingresos(): float
    {
        return (float) $this->ingresosMovimientos()->sum('cantidad');
    }

    /**
     * Relación con las líneas de cotización/vale que salieron de este
     * material (CM-4).
     */
    public function cotizacionDetalles(): HasMany
    {
        return $this->hasMany(CotizacionDetalle::class);
    }

    /**
     * Relación con lo EJECUTADO por personal directo (CM-6).
     */
    public function ejecutados(): HasMany
    {
        return $this->hasMany(Ejecutado::class);
    }

    /**
     * CATALOGO!K (rev 03 del Excel) — total de salidas:
     *
     *   SALIDAS = cotizaciones a contratistas + vales de personal directo
     *             − devoluciones.
     *
     *   - CONTRATISTA (cotización): descuenta al emitir (CM-4).
     *   - PERSONAL DIRECTO (vale): descuenta TAMBIÉN al emitir el vale
     *     (antes, rev 02, esperaba a que se reportara lo EJECUTADO y el
     *     material retirado con vale no se descontaba: el stock salía
     *     inflado).
     *   - EJECUTADO ya NO mueve el stock: solo informa qué se usó y cuánto
     *     queda EN SU PODER. La única fila de EJECUTADO que toca el stock
     *     es la DEVOLUCION (lo no usado vuelve al almacén). Se reporta en
     *     METROS para tuberías, por eso se divide por
     *     factor_metros_por_unidad para volver a la unidad de stock.
     */
    public function salidas(): float
    {
        $salidasContratistas = $this->cantidadEnDocumentos(false);
        $salidasVales = $this->cantidadEnDocumentos(true);

        return $salidasContratistas + $salidasVales - $this->devueltoEnUnidadStock();
    }

    /**
     * CATALOGO!S — "EJECUTADO SIN VALE": avisa si se reportó como usado más
     * de lo que se entregó con vale (falta emitir un vale).
     *
     *   = MAX(0, ejecutado no devuelto
     *              − MAX(0, vales − devoluciones))
     *
     * Todo en unidad de stock. Devuelve 0 cuando no hay nada que revisar.
     */
    public function ejecutadoSinVale(): float
    {
        $factor = max(1.0, (float) $this->factor_metros_por_unidad);
        $usado = (float) $this->ejecutados()
            ->where('movimiento', '<>', Ejecutado::MOVIMIENTO_DEVOLUCION)
            ->sum('cantidad') / $factor;
        $cubierto = max(0.0, $this->cantidadEnDocumentos(true) - $this->devueltoEnUnidadStock());

        return max(0.0, $usado - $cubierto);
    }

    /**
     * Suma de cantidades en cotizaciones (es_vale = false) o vales
     * (es_vale = true) vigentes, en unidad de stock.
     */
    private function cantidadEnDocumentos(bool $esVale): float
    {
        return (float) $this->cotizacionDetalles()
            ->whereHas('cotizacion', fn ($query) => $query->where('es_vale', (int) $esVale))
            ->sum('cantidad');
    }

    /**
     * Total devuelto al almacén (EJECUTADO con MOVIMIENTO = DEVOLUCION),
     * convertido de la unidad reportada (metros) a la unidad de stock.
     */
    private function devueltoEnUnidadStock(): float
    {
        $factor = max(1.0, (float) $this->factor_metros_por_unidad);

        return (float) $this->ejecutados()
            ->where('movimiento', Ejecutado::MOVIMIENTO_DEVOLUCION)
            ->sum('cantidad') / $factor;
    }

    /**
     * CATALOGO!L — STOCK ACTUAL = inicial + ingresos - salidas.
     */
    public function stockActual(): float
    {
        return $this->stock_inicial + $this->ingresos() - $this->salidas();
    }

    /**
     * CATALOGO!N — estado según stock actual vs. stock mínimo.
     */
    public function estado(): string
    {
        $stock = $this->stockActual();

        if ($stock <= 0) {
            return 'SIN STOCK';
        }

        return $stock <= $this->stock_minimo ? 'REPONER' : 'OK';
    }

    /**
     * CATALOGO!P — último precio de compra registrado en INGRESOS (CM-3).
     * El Excel usa LOOKUP(2,1/(...)) para tomar el ÚLTIMO valor no vacío
     * en el orden en que se cargaron las filas; acá se traduce como "la
     * fila de ingreso más reciente (por fecha, y por id como desempate)
     * que tenga precio_compra".
     */
    public function ultimoPrecioIngresos(): ?float
    {
        $ultimo = $this->ingresosMovimientos()
            ->whereNotNull('precio_compra')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->first();

        return $ultimo?->precio_compra;
    }

    /**
     * CATALOGO!E — el precio vigente solo SUBE: si el último precio de
     * INGRESOS es mayor al precio base, ese es el vigente; si no, se queda
     * en el precio base (decisión manual de Turco, ver
     * control-materiales.md: nunca baja solo).
     */
    public function precioVigente(): float
    {
        $ultimo = $this->ultimoPrecioIngresos();

        if ($ultimo !== null && $ultimo > $this->precio_base) {
            return $ultimo;
        }

        return $this->precio_base;
    }

    /**
     * CATALOGO!Q — alerta de precio comparando el ÚLTIMO ingreso contra el
     * precio base (CM-3). Distinta de Ingreso::alertaPrecio() (columna I de
     * INGRESOS, por fila y con umbral): esta es simple mayor/menor/igual.
     *
     *   =IF(OR(ultimo="",base=""),"",
     *       IF(ultimo>base,"SUBIO: vigente actualizado",
     *       IF(ultimo<base,"BAJO: decidir si actualizar BASE","ESTABLE")))
     */
    public function alertaPrecio(): ?string
    {
        $ultimo = $this->ultimoPrecioIngresos();

        if ($ultimo === null) {
            return null;
        }

        if ($ultimo > $this->precio_base) {
            return 'SUBIO: vigente actualizado';
        }

        if ($ultimo < $this->precio_base) {
            return 'BAJO: decidir si actualizar BASE';
        }

        return 'ESTABLE';
    }

    /**
     * CATALOGO!F/G — margen efectivo (propio del ítem si lo tiene, si no
     * el general de parametros_control_materiales) y precio de venta.
     */
    public function margenEfectivo(): float
    {
        return $this->margen_pct ?? ParametroControlMaterial::actual()->margen_general;
    }

    public function precioVentaSinIgv(): float
    {
        return round($this->precioVigente() * (1 + $this->margenEfectivo()), 2);
    }

    public function precioVentaConIgv(): float
    {
        return round($this->precioVentaSinIgv() * (1 + ParametroControlMaterial::actual()->igv), 2);
    }
}
