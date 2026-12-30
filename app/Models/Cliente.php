<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Un solo domicilio fiscal vigente por cliente. */
class Cliente extends Model
{
    use SoftDeletes;

    /** Columna => etiqueta, agrupadas como se capturan y se consultan. */
    public const SECCIONES = [
        'Información general' => ['alias' => 'Alias', 'nombre' => 'Nombre o razón social', 'moneda_base' => 'Moneda base', 'agente_id' => 'Agente de ventas'],
        'Datos fiscales' => ['rfc' => 'RFC', 'regimen_fiscal' => 'Régimen fiscal', 'uso_cfdi' => 'Uso de CFDI habitual', 'codigo_postal' => 'Código postal fiscal'],
        'Domicilio fiscal' => ['calle' => 'Calle', 'numero_exterior' => 'Número exterior', 'numero_interior' => 'Número interior (opcional)', 'colonia' => 'Colonia',
            'localidad' => 'Ciudad o localidad (opcional)', 'municipio' => 'Municipio o alcaldía', 'estado' => 'Estado', 'pais' => 'País'],
    ];

    /** Catálogo c_RegimenFiscal del SAT. */
    public const REGIMENES = [
        '601' => 'General de Ley Personas Morales', '603' => 'Personas Morales con Fines no Lucrativos', '605' => 'Sueldos y Salarios',
        '606' => 'Arrendamiento', '607' => 'Enajenación o Adquisición de Bienes', '608' => 'Demás ingresos', '610' => 'Residentes en el Extranjero',
        '611' => 'Ingresos por Dividendos', '612' => 'Personas Físicas con Actividades Empresariales y Profesionales', '614' => 'Ingresos por intereses',
        '615' => 'Ingresos por obtención de premios', '616' => 'Sin obligaciones fiscales', '620' => 'Sociedades Cooperativas de Producción',
        '621' => 'Incorporación Fiscal', '622' => 'Actividades Agrícolas, Ganaderas, Silvícolas y Pesqueras', '623' => 'Opcional para Grupos de Sociedades',
        '624' => 'Coordinados', '625' => 'Plataformas Tecnológicas', '626' => 'Régimen Simplificado de Confianza',
    ];

    /** Catálogo c_UsoCFDI del SAT. */
    public const USOS_CFDI = [
        'G01' => 'Adquisición de mercancías', 'G02' => 'Devoluciones, descuentos o bonificaciones', 'G03' => 'Gastos en general',
        'I01' => 'Construcciones', 'I02' => 'Mobiliario y equipo de oficina', 'I03' => 'Equipo de transporte', 'I04' => 'Equipo de cómputo y accesorios',
        'I05' => 'Dados, troqueles, moldes y herramental', 'I06' => 'Comunicaciones telefónicas', 'I07' => 'Comunicaciones satelitales', 'I08' => 'Otra maquinaria y equipo',
        'D01' => 'Honorarios médicos y gastos hospitalarios', 'D02' => 'Gastos médicos por incapacidad o discapacidad', 'D03' => 'Gastos funerales', 'D04' => 'Donativos',
        'D05' => 'Intereses reales por créditos hipotecarios', 'D06' => 'Aportaciones voluntarias al SAR', 'D07' => 'Primas de seguros de gastos médicos',
        'D08' => 'Transportación escolar obligatoria', 'D09' => 'Depósitos en cuentas para el ahorro', 'D10' => 'Servicios educativos',
        'S01' => 'Sin efectos fiscales', 'CP01' => 'Pagos', 'CN01' => 'Nómina',
    ];

    public function getFillable(): array
    {
        return array_keys(array_merge(...array_values(self::SECCIONES)));
    }

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    /** El vendedor asignado sigue pudiendo recibir clientes. */
    public function agenteDisponible(): bool
    {
        return $this->agente !== null && User::vendedores()->whereKey($this->agente_id)->exists();
    }

    public function agente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'agente_id')->withTrashed();
    }

    /** Cada vendedor ve solo su cartera, salvo permiso para ver todos. */
    public function scopeVisiblesPara(Builder $consulta, User $usuario): void
    {
        if ($usuario->cannot('catalogos.clientes.ver_todos')) {
            $consulta->where('agente_id', $usuario->id);
        }
    }
}
