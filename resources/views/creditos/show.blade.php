<x-app-layout>
    <x-slot name="title">Crédito {{ $credito->numero }}</x-slot>
    @include('components.errores-validacion')
    @if($credito->estado === 'cedido')
        <p class="page-subtitle">Crédito dado de baja por venta de cartera. El plan y los recibos muestran los movimientos históricos.</p>
    @elseif($credito->calculo_interes === 'diario')
        <p class="page-subtitle">El plan muestra capital e intereses devengados, sin intereses de períodos futuros. Último cálculo: {{ $credito->fecha_ultimo_devengo?->format('d/m/Y') ?? 'pendiente' }}. Al registrar un pago se actualizan los importes hasta su fecha.</p>
    @endif

    <div class="page-header">
        <div class="page-header-left">
            <h1 class="page-title">{{ $credito->numero }}</h1>
            <div class="page-subtitle" style="display: flex; align-items: center; gap: 1rem; flex-wrap: wrap;">
                <span style="font-weight: 600;">{{ $credito->condicionCredito?->nombre ?? 'Sin condición' }}</span>
                <span>•</span>
                <a href="{{ route('clientes.show', $credito->cliente) }}" style="font-weight: 600; color: var(--primary-600);">
                    {{ $credito->cliente->nombre }}
                </a>
                @php
                    $colors = [
                        'pendiente_aprobacion' => 'warning',
                        'aprobado'   => 'info',
                        'vigente'    => 'success',
                        'vencido'    => 'warning',
                        'incobrable' => 'danger',
                        'cancelado'  => 'neutral',
                        'rechazado'  => 'danger',
                        'refinanciado' => 'info',
                        'cedido' => 'neutral',
                    ];
                    $labels = [
                        'pendiente_aprobacion' => 'PENDIENTE APROBACIÓN',
                        'aprobado'   => 'APROBADO',
                        'vigente'    => 'VIGENTE',
                        'vencido'    => 'VENCIDO',
                        'incobrable' => 'INCOBRABLE',
                        'cancelado'  => 'CANCELADO',
                        'rechazado'  => 'RECHAZADO',
                        'refinanciado' => 'REFINANCIADO',
                        'cedido' => 'CEDIDO',
                    ];
                @endphp
                <span class="badge badge-{{ $colors[$credito->estado] ?? 'neutral' }}">
                    {{ $labels[$credito->estado] ?? strtoupper($credito->estado) }}
                </span>
            </div>
        </div>
        <div class="page-actions" style="display: flex; gap: 0.75rem;">
            @if(config('erp.modo_academico') && $credito->venta)
                @can('view', $credito->venta)<a class="btn btn-secondary" href="{{ route('facturacion.json-academico', $credito->venta) }}">Ver JSON académico</a>@endcan
            @endif
            @can('expedientes.view')<a class="btn btn-secondary" href="{{ route('expedientes.credito', $credito) }}">Expediente documental</a>@endcan
            @can('declareUncollectible', $credito)
                <button type="button" onclick="document.getElementById('modalIncobrable').style.display='flex'" class="btn btn-secondary">Trasladar a incobrables</button>
            @endcan
            @can('processPayment', $credito)
                <button onclick="document.getElementById('modalPago').style.display='flex'" class="btn btn-success">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Registrar Pago
                </button>
            @endcan
            @can('approve', $credito)
                <button onclick="document.getElementById('modalAprobar').style.display='flex'" class="btn btn-primary">
                    ✓ Aprobar Crédito
                </button>
            @endcan
            @can('reject', $credito)
                <button onclick="document.getElementById('modalRechazar').style.display='flex'" class="btn btn-secondary" style="color: var(--danger-600);">
                    ✕ Rechazar
                </button>
            @endcan
        </div>
    </div>

    <div class="card" style="margin-bottom:1rem;"><div class="card-body" style="display:flex;gap:2rem;flex-wrap:wrap;">
        <div><strong>Vendedor de origen:</strong> {{ $credito->vendedorOrigen?->nombre ?? 'No documentado' }}@if($credito->vendedor_origen_reconstruido) <small>(atribución histórica reconstruida)</small>@endif</div>
        <div><strong>Responsable actual de cartera:</strong>
            @if($credito->vendedor) @can('viewAny',\App\Models\Vendedor::class)<a href="{{ route('vendedores.show',$credito->vendedor) }}">{{ $credito->vendedor->nombre }}</a>@else {{ $credito->vendedor->nombre }} @endcan
            @else Sin asignar @can('assign',\App\Models\Vendedor::class)<a href="{{ route('vendedores.pendientes') }}">Documentar responsable</a>@endcan @endif
        </div>
    </div></div>
    {{-- Alerta de pendiente de aprobación --}}
    @if($credito->estado === 'pendiente_aprobacion')
    <div class="alert alert-warning" style="margin-bottom: 1.5rem;">
        <div class="alerta-contenido">
            <strong>Este crédito requiere aprobación manual.</strong>
            <p>El cliente no cumple los criterios de aprobación automática o la documentación está en revisión.</p>
            @if(!empty($requisitosFaltantes))
                <p><strong>Requisitos pendientes de aprobación</strong></p>
                <ul class="alerta-lista">
                    @foreach($requisitosFaltantes as $req)
                        <li>{{ $req }}</li>
                    @endforeach
                </ul>
            @else
                <p>Todos los requisitos documentales exigidos se encuentran cumplidos.</p>
            @endif
        </div>
    </div>
    @endif

    {{-- Resumen de la factura de origen --}}
    @if($credito->venta)
    <div class="card" style="margin-bottom: 1.5rem; border-left: 4px solid var(--primary-500);">
        <div class="card-body" style="display: flex; align-items: center; gap: 2rem; flex-wrap: wrap;">
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">FACTURA DE ORIGEN</div>
                <div style="font-family: monospace; font-weight: 700; font-size: 1rem; color: var(--primary-700);">
                    {{ $credito->venta->numero_control }}
                </div>
            </div>
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">FECHA EMISIÓN</div>
                <div style="font-weight: 600;">{{ $credito->venta->fecha_emision?->format('d/m/Y') }}</div>
            </div>
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">TIPO DOCUMENTO</div>
                <div style="font-weight: 600;">
                    @php $tiposDoc = ['01'=>'FCF','03'=>'CCF','TL'=>'Ticket','05'=>'NC','06'=>'ND']; @endphp
                    {{ $tiposDoc[$credito->venta->tipo_documento] ?? $credito->venta->tipo_documento }}
                </div>
            </div>
            <div style="margin-left: auto;">
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">TOTAL FACTURA</div>
                <div style="font-size: 1.5rem; font-weight: 700; color: var(--primary-700);">
                    ${{ number_format($credito->venta->total_pagar, 2) }}
                </div>
            </div>
            {{-- Mercadería comprada --}}
            @if($credito->venta->detalles->count() > 0)
            <div style="width: 100%; border-top: 1px solid var(--neutral-200); padding-top: 0.75rem; margin-top: 0.25rem;">
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.5rem; text-transform: uppercase; letter-spacing: 0.05em;">
                    Mercadería comprada a crédito
                </div>
                <div style="display: flex; flex-wrap: wrap; gap: 0.75rem;">
                    @foreach($credito->venta->detalles as $det)
                    <div style="background: var(--neutral-50); border: 1px solid var(--neutral-200); border-radius: 0.5rem; padding: 0.4rem 0.75rem; font-size: 0.82rem;">
                        <strong>{{ $det->cantidad }} ×</strong> {{ $det->producto?->nombre ?? 'Producto' }}
                        <span style="color: var(--neutral-500);">(${{ number_format($det->precio_unitario, 2) }} c/u)</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>
    @endif

    {{-- Stats cards --}}
    <div class="grid-stats">
        <div class="stat-card">
            <div class="stat-card-label">Valor Mercadería a Crédito</div>
            <div class="stat-card-value">${{ number_format($credito->monto_original, 2) }}</div>
            <div class="stat-card-change" style="margin-top: 0.5rem; background: var(--neutral-100); color: var(--neutral-600);">
                {{ $credito->tipo_credito_label }}
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Saldo Pendiente</div>
            <div class="stat-card-value">${{ number_format($credito->saldo_actual, 2) }}</div>
            <div class="stat-card-change" style="margin-top: 0.5rem; background: var(--neutral-100); color: var(--neutral-600);">
                {{ number_format($credito->porcentaje_pagado, 1) }}% pagado
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-card-label">Plan de Pago</div>
            <div class="stat-card-value">{{ $credito->numero_cuotas }} cuotas</div>
            <div class="stat-card-change" style="margin-top: 0.5rem; background: var(--neutral-100); color: var(--neutral-600);">
                {{ $credito->frecuencia_label }} · Vence: {{ $credito->fecha_vencimiento?->format('d/m/Y') }}
            </div>
        </div>
        <div class="stat-card" style="--stat-color: {{ $credito->dias_mora > 0 ? 'var(--danger-500)' : 'var(--success-500)' }};">
            <div class="stat-card-label">Mora</div>
            <div class="stat-card-value" style="color: {{ $credito->dias_mora > 0 ? 'var(--danger-600)' : 'var(--success-600)' }}">
                @if($credito->dias_mora > 0)
                    {{ $credito->dias_mora }} días · ${{ number_format($credito->mora_acumulada, 2) }}
                @else
                    Al día
                @endif
            </div>
            @if($credito->cuota_pendiente)
            <div class="stat-card-change {{ $credito->dias_mora > 0 ? 'down' : '' }}" style="margin-top: 0.5rem;">
                Próx. pago: {{ $credito->cuota_pendiente->fecha_vencimiento?->format('d/m/Y') }}
                (${{ number_format($credito->cuota_pendiente->saldo_por_pagar, 2) }})
            </div>
            @endif
        </div>
    </div>

    {{-- Condiciones del crédito --}}
    @if($credito->condicionCredito)
    <div class="card" style="margin-top: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title">Condiciones del Crédito</h3>
        </div>
        <div class="card-body" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1.5rem;">
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">CONDICIÓN</div>
                <div style="font-weight: 600;">{{ $credito->condicionCredito->nombre }}</div>
            </div>
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">INTERÉS ANUAL</div>
                <div style="font-weight: 600;">
                    @if((float)$credito->tasa_interes_anual > 0)
                        {{ number_format($credito->tasa_interes_anual, 2) }}%
                    @else
                        <span style="color: var(--success-600);">Sin interés</span>
                    @endif
                </div>
            </div>
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">MORA MENSUAL</div>
                <div style="font-weight: 600;">{{ number_format($credito->tasa_mora_mensual, 2) }}%</div>
            </div>
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">DÍAS DE GRACIA</div>
                <div style="font-weight: 600;">{{ $credito->dias_gracia }} días</div>
            </div>
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">FRECUENCIA PAGO</div>
                <div style="font-weight: 600;">{{ $credito->frecuencia_label }}</div>
            </div>
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">PRIMERA CUOTA</div>
                <div style="font-weight: 600;">{{ $credito->fecha_primera_cuota?->format('d/m/Y') }}</div>
            </div>
            @if($credito->aprobado_por)
            <div>
                <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.25rem;">APROBADO POR</div>
                <div style="font-weight: 600;">{{ $credito->aprobador?->name ?? '—' }}</div>
                <div style="font-size: 0.75rem; color: var(--neutral-400);">{{ $credito->fecha_aprobacion?->format('d/m/Y') }}</div>
            </div>
            @endif
        </div>
        @if($credito->motivo_aprobacion)
        <div class="card-footer" style="font-size: 0.82rem; color: var(--neutral-600);">
            <strong>Nota de aprobación:</strong> {{ $credito->motivo_aprobacion }}
        </div>
        @endif
    </div>
    @endif

    {{-- Secuencia de Cobranza de la Clase --}}
    @if(isset($secuencia))
    <div class="card mb-4" style="margin-top: 1.5rem; border-top: 4px solid var(--{{ $secuencia->etapa_badge }}-500);">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <div style="display: flex; align-items: center; gap: 0.5rem;">
                    <span class="badge badge-{{ $secuencia->etapa_badge }}" style="font-weight: 800; font-size: 0.8125rem;">
                        Etapa {{ $secuencia->etapa_info['orden'] }}: {{ $secuencia->etapa_nombre }}
                    </span>
                    <h3 class="card-title" style="margin: 0;">Secuencia de Cobranza del Crédito</h3>
                </div>
                <p style="font-size: 0.8125rem; color: var(--neutral-500); margin-top: 0.25rem;">
                    Ingreso a esta etapa: {{ $secuencia->fecha_ingreso_etapa?->format('d/m/Y') }} • Estado de gestión: <strong>{{ strtoupper(str_replace('_', ' ', $secuencia->estado)) }}</strong>
                </p>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <a href="{{ route('cobros.notificaciones', ['buscar' => $credito->numero, 'criterio' => 'pendientes']) }}" class="btn btn-primary" style="font-size: 0.8125rem;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3zm-8.27 4a2 2 0 0 1-3.46 0"/>
                    </svg>
                    <span>Notificar / Llamar</span>
                </a>
                <button type="button" class="btn btn-secondary" style="font-size: 0.8125rem;" onclick="document.getElementById('modalEscalarCredito').style.display = 'flex';">
                    <span>Escalar Etapa →</span>
                </button>
            </div>
        </div>
        <div class="card-body">
            {{-- Stepper visual de las 5 etapas --}}
            <div style="display: grid; grid-template-columns: repeat(5, 1fr); gap: 0.5rem; margin-bottom: 1rem;">
                @foreach(\App\Models\CobranzaSecuencia::ETAPAS as $eKey => $eInfo)
                    @php
                        $esActual = $secuencia->etapa_actual === $eKey;
                        $esPasada = $eInfo['orden'] < $secuencia->etapa_info['orden'];
                    @endphp
                    <div style="background: {{ $esActual ? 'var(--primary-50)' : ($esPasada ? 'var(--neutral-100)' : '#ffffff') }}; border: 1px solid {{ $esActual ? 'var(--primary-500)' : 'var(--neutral-200)' }}; border-radius: var(--radius-sm); padding: 0.6rem; text-align: center;">
                        <div style="font-size: 0.7rem; font-weight: 700; color: {{ $esActual ? 'var(--primary-700)' : 'var(--neutral-500)' }};">
                            {{ $esPasada ? '✓' : $eInfo['orden'].'.' }} {{ $eInfo['nombre'] }}
                        </div>
                        <div style="font-size: 0.65rem; color: var(--neutral-400); margin-top: 0.15rem;">
                            {{ $eInfo['dias_mora_sugeridos'] }}
                        </div>
                    </div>
                @endforeach
            </div>

            @if($secuencia->motivo_escalamiento)
                <div style="font-size: 0.8125rem; color: var(--neutral-700); background: var(--neutral-50); padding: 0.6rem 0.8rem; border-radius: var(--radius-sm); margin-bottom: 0.75rem;">
                    <strong>Último motivo de escalamiento:</strong> {{ $secuencia->motivo_escalamiento }}
                    @if($secuencia->usuarioEscalado)
                        <span style="color: var(--neutral-500);"> — Por {{ $secuencia->usuarioEscalado->name }}</span>
                    @endif
                </div>
            @endif

            {{-- Historial de Notificaciones y Respuestas de este crédito --}}
            @if($credito->notificacionesCobro->isNotEmpty())
                <div style="margin-top: 1rem;">
                    <div style="font-size: 0.8125rem; font-weight: 700; color: var(--neutral-700); margin-bottom: 0.5rem;">
                        Historial de Notificaciones y Respuestas del Cliente en este Crédito:
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                        @foreach($credito->notificacionesCobro->take(5) as $n)
                            <div style="background: #ffffff; border: 1px solid var(--neutral-200); border-radius: var(--radius-sm); padding: 0.6rem 0.8rem; display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; font-size: 0.8125rem;">
                                <div>
                                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                                        <span class="badge badge-{{ $n->canal_badge }}" style="font-size: 0.7rem;">{{ $n->canal_label }}</span>
                                        <strong>{{ $n->asunto }}</strong>
                                        <span style="color: var(--neutral-400); font-size: 0.75rem;">{{ $n->fecha_envio->format('d/m/Y H:i') }}</span>
                                    </div>
                                    <div style="color: var(--neutral-600); font-size: 0.75rem; margin-top: 0.2rem;">
                                        {{ $n->notas_respuesta ?? $n->mensaje }}
                                    </div>
                                </div>
                                <span class="badge badge-{{ $n->estado_respuesta_badge }}" style="font-weight: 700;">
                                    {{ $n->estado_respuesta_label }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Modal para Escalar este Crédito --}}
    <div id="modalEscalarCredito" class="modal-overlay" style="display: none; align-items: center; justify-content: center;">
        <div class="modal" style="max-width: 480px; width: 100%;">
            <div class="modal-header">
                <div>
                    <h3 class="modal-title">Escalar Secuencia de Cobranza</h3>
                    <p style="font-size: 0.8125rem; color: var(--neutral-500); margin-top: 0.2rem;">
                        Crédito {{ $credito->numero }} ({{ $credito->dias_mora }} días mora)
                    </p>
                </div>
                <button type="button" class="modal-close" onclick="document.getElementById('modalEscalarCredito').style.display='none';">✕</button>
            </div>
            <form method="POST" action="{{ route('cobros.secuencia.escalar', $credito) }}">
                @csrf
                <div class="modal-body" style="display: flex; flex-direction: column; gap: 1rem;">
                    <div>
                        <label class="form-label">Nueva Etapa en la Secuencia</label>
                        <select name="etapa_destino" class="form-control" required onchange="document.getElementById('mAgencia').style.display = (this.value==='agencia_cobranza')?'block':'none'; document.getElementById('mLegal').style.display = (this.value==='recurso_legal')?'block':'none';">
                            @foreach(\App\Models\CobranzaSecuencia::ETAPAS as $ek => $ei)
                                <option value="{{ $ek }}" {{ $secuencia->etapa_actual === $ek ? 'selected' : '' }}>
                                    Etapa {{ $ei['orden'] }}: {{ $ei['nombre'] }} ({{ $ei['dias_mora_sugeridos'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div id="mAgencia" style="display: none;">
                        <label class="form-label">Nombre de la Agencia Externa</label>
                        <input type="text" name="agencia_nombre" class="form-control" placeholder="Nombre del despacho...">
                    </div>
                    <div id="mLegal" style="display: none;">
                        <label class="form-label">Referencia del Juicio / Juzgado</label>
                        <input type="text" name="expediente_legal_referencia" class="form-control" placeholder="Referencia legal...">
                    </div>
                    <div>
                        <label class="form-label">Motivo del Escalamiento</label>
                        <textarea name="motivo" rows="3" class="form-control" required placeholder="Justificación de la decisión según política o comportamiento del cliente..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalEscalarCredito').style.display='none';">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Confirmar Escalamiento</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- Las Cuatro Variables de la Política de Crédito --}}
    <div class="card mb-4" style="margin-top: 1.5rem;">
        <div class="card-header">
            <div>
                <h3 class="card-title">Las Cuatro Variables de la Política de Crédito</h3>
                <p style="font-size: 0.8125rem; color: var(--neutral-500); margin-top: 0.2rem;">
                    Parámetros aplicados al crédito comercial {{ $credito->numero }}.
                </p>
            </div>
        </div>
        <div class="card-body">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem;">
                {{-- 1. Período de Crédito --}}
                <div style="background: var(--neutral-50); border: 1px solid var(--neutral-200); border-radius: var(--radius-sm); padding: 1rem;">
                    <div style="font-size: 0.75rem; font-weight: 700; color: var(--primary-700); text-transform: uppercase;">
                        1. Período de Crédito
                    </div>
                    <div style="font-size: 0.8125rem; color: var(--neutral-600); margin-top: 0.2rem;">
                        ¿Cuánto tiempo tiene para pagar?
                    </div>
                    <div style="font-size: 1.125rem; font-weight: 700; color: var(--neutral-900); margin-top: 0.5rem;">
                        {{ $credito->plazo_dias }} días totales
                    </div>
                    <div style="font-size: 0.75rem; color: var(--neutral-600); margin-top: 0.25rem;">
                        {{ $credito->numero_cuotas }} cuotas {{ $credito->frecuencia_label }} • Vence {{ $credito->fecha_vencimiento?->format('d/m/Y') }}
                    </div>
                </div>

                {{-- 2. Normas de Crédito --}}
                <div style="background: var(--neutral-50); border: 1px solid var(--neutral-200); border-radius: var(--radius-sm); padding: 1rem;">
                    <div style="font-size: 0.75rem; font-weight: 700; color: var(--primary-700); text-transform: uppercase;">
                        2. Normas de Crédito
                    </div>
                    <div style="font-size: 0.8125rem; color: var(--neutral-600); margin-top: 0.2rem;">
                        ¿Requisitos y límites de aprobación?
                    </div>
                    <div style="font-size: 0.9375rem; font-weight: 700; color: var(--neutral-900); margin-top: 0.5rem;">
                        Límite auto-aprobado: ${{ number_format($credito->condicionCredito?->monto_auto_aprobado ?? 500, 2) }}
                    </div>
                    <div style="font-size: 0.75rem; color: var(--neutral-600); margin-top: 0.25rem;">
                        DUI: {{ $credito->dui_verificado ? 'Verificado ✓' : 'Pendiente' }} • Fiadores: {{ $credito->fiadores->count() }} registrados
                    </div>
                </div>

                {{-- 3. Política de Cobranza --}}
                <div style="background: var(--neutral-50); border: 1px solid var(--neutral-200); border-radius: var(--radius-sm); padding: 1rem;">
                    <div style="font-size: 0.75rem; font-weight: 700; color: var(--primary-700); text-transform: uppercase;">
                        3. Política de Cobranza
                    </div>
                    <div style="font-size: 0.8125rem; color: var(--neutral-600); margin-top: 0.2rem;">
                        ¿Seguimiento y acciones ante mora?
                    </div>
                    <div style="font-size: 0.9375rem; font-weight: 700; color: var(--neutral-900); margin-top: 0.5rem;">
                        {{ $credito->dias_gracia }} días de gracia
                    </div>
                    <div style="font-size: 0.75rem; color: var(--neutral-600); margin-top: 0.25rem;">
                        Mora: {{ number_format($credito->tasa_mora_mensual, 2) }}% mensual • Escalamiento progresivo de la clase
                    </div>
                </div>

                {{-- 4. Descuento por Pronto Pago (2/10, neto 30) --}}
                @php
                    $diasPP = $credito->dias_pronto_pago ?? 10;
                    $pctPP = (float) ($credito->descuento_pronto_pago ?? 2.0);
                    $terminoPP = $credito->termino_pago ?? "{$pctPP}/{$diasPP}, neto 30";
                    $fechaBase = $credito->fecha_solicitud ?? $credito->created_at;
                    $fechaLimitePP = $credito->fecha_limite_pronto_pago ?? $fechaBase->copy()->addDays($diasPP);
                    $calificaPP = today()->lte($fechaLimitePP);
                    $ahorroPP = round((float)$credito->monto_original * ($pctPP / 100), 2);
                    $montoConPP = round((float)$credito->monto_original - $ahorroPP, 2);
                @endphp
                <div style="background: {{ $calificaPP ? 'var(--success-50)' : 'var(--neutral-50)' }}; border: 1px solid {{ $calificaPP ? 'var(--success-200)' : 'var(--neutral-200)' }}; border-radius: var(--radius-sm); padding: 1rem;">
                    <div style="font-size: 0.75rem; font-weight: 700; color: {{ $calificaPP ? 'var(--success-800)' : 'var(--primary-700)' }}; text-transform: uppercase;">
                        4. Descuento por Pronto Pago
                    </div>
                    <div style="font-size: 0.8125rem; color: var(--neutral-600); margin-top: 0.2rem;">
                        Término comercial: <strong>{{ $terminoPP }}</strong>
                    </div>
                    <div style="font-size: 0.9375rem; font-weight: 700; color: {{ $calificaPP ? 'var(--success-700)' : 'var(--neutral-700)' }}; margin-top: 0.5rem;">
                        {{ $pctPP }}% de descuento (hasta {{ $fechaLimitePP->format('d/m/Y') }})
                    </div>
                    <div style="font-size: 0.75rem; color: var(--neutral-700); margin-top: 0.25rem;">
                        @if($calificaPP)
                            <span class="badge badge-success" style="font-size: 0.7rem;">¡Califica para pronto pago!</span><br>
                            Paga <strong>${{ number_format($montoConPP, 2) }}</strong> (Ahorro de ${{ number_format($ahorroPP, 2) }})
                        @else
                            <span style="color: var(--neutral-500);">Plazo de descuento superado. Vence el total de ${{ number_format($credito->monto_original, 2) }} al día {{ $credito->plazo_dias }}.</span>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Las Cinco C del Crédito (+ Criterios Ampliados) --}}
    @if(isset($evaluacionCincoC))
    <div class="card mb-4" style="margin-top: 1.5rem;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <h3 class="card-title">Evaluación de las Cinco C del Crédito</h3>
                <p style="font-size: 0.8125rem; color: var(--neutral-500); margin-top: 0.2rem;">
                    Análisis crediticio integral del cliente y garantías según el estándar de la clase.
                </p>
            </div>
            <div style="display: flex; align-items: center; gap: 0.75rem;">
                <span class="badge badge-{{ $evaluacionCincoC['semaforo']['color'] }}" style="font-size: 0.875rem; font-weight: 800; padding: 0.4rem 0.8rem;">
                    {{ $evaluacionCincoC['semaforo']['label'] }} ({{ $evaluacionCincoC['score_total'] }}/100)
                </span>
            </div>
        </div>
        <div class="card-body">
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
                @foreach($evaluacionCincoC['cinco_c'] as $cKey => $cItem)
                    <div style="background: #ffffff; border: 1px solid var(--neutral-200); border-radius: var(--radius-sm); padding: 0.875rem;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.35rem;">
                            <span style="font-weight: 700; color: var(--neutral-900); font-size: 0.9375rem;">
                                {{ $cItem['nombre'] }}
                            </span>
                            <span class="badge badge-{{ $cItem['score'] >= 75 ? 'success' : ($cItem['score'] >= 60 ? 'warning' : 'danger') }}" style="font-weight: 800;">
                                {{ $cItem['score'] }} pts
                            </span>
                        </div>
                        <div style="font-size: 0.75rem; color: var(--primary-700); font-weight: 600; margin-bottom: 0.35rem;">
                            {{ $cItem['pregunta'] }}
                        </div>
                        <div style="font-size: 0.75rem; color: var(--neutral-600); line-height: 1.4;">
                            {{ $cItem['diagnostico'] }}
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Criterios Ampliados del Docente --}}
            <div style="border-top: 1px solid var(--neutral-200); padding-top: 1rem;">
                <div style="font-size: 0.8125rem; font-weight: 700; color: var(--neutral-700); margin-bottom: 0.75rem; text-transform: uppercase;">
                    Criterios Ampliados del Docente:
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 1rem;">
                    @foreach($evaluacionCincoC['criterios_ampliados'] as $amp)
                        <div style="background: var(--neutral-50); border: 1px solid var(--neutral-200); border-radius: var(--radius-sm); padding: 0.75rem;">
                            <div style="font-weight: 700; font-size: 0.875rem; color: var(--neutral-900);">
                                {{ $amp['nombre'] }}
                            </div>
                            <div style="font-size: 0.75rem; color: var(--neutral-500); margin-bottom: 0.35rem;">
                                {{ $amp['descripcion'] }}
                            </div>
                            <div style="font-size: 0.8125rem; font-weight: 600; color: var(--primary-800);">
                                {{ $amp['estado'] }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    @endif
        {{-- Plan de Cuotas --}}
        <div class="card" style="grid-column: span 2;">
            <div class="card-header">
                <h3 class="card-title">Plan de Cuotas</h3>
            </div>
            <p style="padding: 0.75rem 1.5rem; margin: 0; color: var(--neutral-500); font-size: 0.82rem;">
                El total de cada cuota corresponde al plan original. Los abonos y el importe pendiente se actualizan con cada pago.
            </p>
            <div class="card-body" style="padding: 0;">
                @if($credito->cuotas->isEmpty())
                    <div class="empty-state" style="padding: 2rem;">
                        @if($credito->estado === 'pendiente_aprobacion')
                            <p class="empty-state-text">El plan de cuotas se generará al aprobar el crédito.</p>
                        @else
                            <p class="empty-state-text">No hay cuotas generadas para este crédito.</p>
                        @endif
                    </div>
                @else
                <div class="data-table-wrapper" tabindex="0" role="region" aria-label="Tabla de datos; desplaza horizontalmente para ver todas las columnas" style="max-height: 400px;">
                    <table class="data-table" aria-label="Plan de cuotas">
                        <thead>
                            <tr>
                                <th>No.</th>
                                <th>Vencimiento</th>
                                <th class="text-right">Capital</th>
                                @if($credito->tiene_interes)
                                <th class="text-right">Interés</th>
                                @endif
                                <th class="text-right">Total Cuota</th>
                                <th class="text-right">Mora</th>
                                <th class="text-right">Abonado</th>
                                <th class="text-right">Pendiente de cuota</th>
                                <th>Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($credito->cuotas as $cuota)
                            <tr style="{{ $cuota->esta_vencida ? 'background: rgba(239,68,68,0.04);' : '' }}">
                                <td>{{ $cuota->numero_cuota }}</td>
                                <td>{{ $cuota->fecha_vencimiento?->format('d/m/Y') }}</td>
                                <td style="text-align: right;">${{ number_format($cuota->capital, 2) }}</td>
                                @if($credito->tiene_interes)
                                <td style="text-align: right;">${{ number_format($cuota->interes, 2) }}</td>
                                @endif
                                <td style="text-align: right; font-weight: 600;">${{ number_format($cuota->total, 2) }}</td>
                                <td style="text-align: right; color: {{ $cuota->mora > 0 ? 'var(--danger-600)' : 'var(--neutral-400)' }};">
                                    @if($cuota->mora > 0)
                                        ${{ number_format($cuota->mora, 2) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td style="text-align: right;">${{ number_format($cuota->monto_pagado, 2) }}</td>
                                <td style="text-align: right;">${{ number_format($cuota->saldo_por_pagar, 2) }}</td>
                                <td>
                                    @php
                                        $cEstado = match($cuota->estado) {
                                            'pagada'   => 'success',
                                            'vencida'  => 'danger',
                                            'parcial'  => 'warning',
                                            default    => 'neutral',
                                        };
                                    @endphp
                                    <span class="badge badge-{{ $cEstado }}">{{ ucfirst($cuota->estado) }}</span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>

        {{-- Historial de Pagos --}}
        <div class="card" style="grid-column: span 2;">
            <div class="card-header">
                <h3 class="card-title">Historial de Pagos</h3>
            </div>
            <div class="card-body" style="padding: 0;">
                <div class="data-table-wrapper" tabindex="0" role="region" aria-label="Tabla de datos; desplaza horizontalmente para ver todas las columnas">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Recibo</th>
                                <th>Fecha</th>
                                <th>Forma Pago</th>
                                <th class="text-right">Capital</th>
                                <th class="text-right">Interés</th>
                                <th class="text-right">Mora</th>
                                <th class="text-right">Total</th>
                                <th class="text-right">Saldo Después</th>
                                <th>Aplicación Cuotas</th>
                                <th>Comprobante</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($credito->pagos as $pago)
                            <tr>
                                <td style="font-family: monospace; font-size: 0.8rem;">{{ $pago->numero_recibo }}</td>
                                <td>{{ $pago->fecha_pago?->format('d/m/Y') }}</td>
                                <td>{{ ucfirst($pago->forma_pago) }}</td>
                                <td style="text-align: right;">${{ number_format($pago->abono_capital, 2) }}</td>
                                <td style="text-align: right;">${{ number_format($pago->pago_interes, 2) }}</td>
                                <td style="text-align: right; color: var(--danger-600);">${{ number_format($pago->pago_mora, 2) }}</td>
                                <td style="text-align: right; font-weight: 600; color: var(--success-600);">${{ number_format($pago->monto_total, 2) }}</td>
                                <td style="text-align: right; color: var(--neutral-600);">${{ number_format($pago->saldo_despues, 2) }}</td>
                                <td style="font-size: 0.75rem;">
                                    @if($pago->aplicaciones->count() > 0)
                                        @foreach($pago->aplicaciones as $apl)
                                            <div>
                                                Cuota #{{ $apl->cuota?->numero_cuota }}: ${{ number_format($apl->monto_total, 2) }}
                                                (Cap: ${{ number_format($apl->abono_capital, 2) }}, Int: ${{ number_format($apl->pago_interes, 2) }}, Mora: ${{ number_format($apl->pago_mora, 2) }})
                                            </div>
                                        @endforeach
                                    @else
                                        <span>{{ $pago->cuota ? 'Cuota #'.$pago->cuota->numero_cuota : 'Detalle histórico no disponible' }}</span>
                                    @endif
                                </td>
                                <td><a href="{{ route('creditos.pagos.recibo', [$credito, $pago]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-secondary" aria-label="Imprimir recibo {{ $pago->numero_recibo }}">Imprimir recibo</a></td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="10">
                                    <div class="empty-state" style="padding: 1.5rem;">
                                        <p class="empty-state-text" style="margin-bottom: 0;">No se han registrado pagos.</p>
                                    </div>
                                </td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @can('viewIncobrables', \App\Models\Credito::class)
        @if($credito->cuentasIncobrables->isNotEmpty())
        <div class="card" style="margin-top: 1.5rem;">
            <div class="card-header"><h3 class="card-title">Historial de cuentas incobrables</h3>
                <a href="{{ route('incobrables.index', ['buscar' => $credito->numero, 'estado' => 'todas']) }}" class="btn btn-sm btn-secondary">Ver en cartera</a></div>
            <div class="card-body">
                @foreach($credito->cuentasIncobrables as $cuenta)
                    <p><strong>{{ $cuenta->declarado_at?->format('d/m/Y H:i') ?? 'Fecha original no disponible' }}</strong> — {{ $cuenta->declaradoPor?->name ?? 'Responsable no disponible' }}<br>
                        {{ $cuenta->motivo }}<br>Capital al traslado: ${{ number_format($cuenta->saldo_capital, 2) }}. Total registrado: ${{ number_format($cuenta->saldo_total, 2) }}.</p>
                    @if($cuenta->reactivado_at)
                        <p>Reactivado el {{ $cuenta->reactivado_at->format('d/m/Y H:i') }} por {{ $cuenta->reactivadoPor?->name ?? 'Responsable no disponible' }}: {{ $cuenta->motivo_reactivacion }}</p>
                    @endif
                @endforeach
            </div>
        </div>
        @endif
    @endcan
    @if($enGestionExterna)
        <div class="card" style="margin-top: 1.5rem;"><p class="card-body">Crédito en gestión externa. Finaliza el encargo en Cartera de cuentas incobrables para reactivar el cobro interno.</p></div>
    @elseif(Gate::allows('reactivate', $credito))
        <div class="card" style="margin-top: 1.5rem;"><div class="card-body">
            <h3>Reactivar crédito para cobro</h3>
            <p>Se conserva el saldo, los pagos y el plan de cuotas. El traslado permanece en el historial de incobrables.</p>
            <form method="POST" action="{{ route('creditos.reactivar', $credito) }}">
                @csrf
                <label class="form-label" for="motivo-reactivacion">Motivo</label>
                <textarea class="form-textarea" id="motivo-reactivacion" name="motivo" rows="3" required minlength="10" maxlength="2000">{{ old('motivo') }}</textarea>
                <button type="submit" class="btn btn-primary">Confirmar reactivación</button>
            </form>
        </div></div>
    @endif

    @can('declareUncollectible', $credito)
    <div id="modalIncobrable" class="modal-overlay" style="display: none;">
        <div class="modal modal-formulario modal-formulario--riesgo" role="dialog" aria-labelledby="modal-incobrable-titulo">
            <div class="modal-header">
                <x-modal-icono tipo="aviso" />
                <h3 class="modal-title" id="modal-incobrable-titulo">Trasladar a cuentas incobrables</h3>
                <button type="button" class="modal-close" aria-label="Cerrar" onclick="document.getElementById('modalIncobrable').style.display='none'">×</button>
            </div>
            <form method="POST" action="{{ route('creditos.incobrable', $credito) }}">
                @csrf
                <div class="modal-body">
                    <p>El crédito {{ $credito->numero }} quedará en la cartera de incobrables. Se conservarán el saldo, las cuotas y los pagos. Para recibir nuevos pagos deberá reactivarse.</p>
                    <label class="form-label" for="motivo-incobrable">Motivo del traslado</label>
                    <textarea class="form-textarea" id="motivo-incobrable" name="motivo" rows="4" required minlength="10" maxlength="2000">{{ old('motivo') }}</textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="document.getElementById('modalIncobrable').style.display='none'">Cancelar</button>
                    <button type="submit" class="btn btn-danger">Confirmar traslado</button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    @can('processPayment', $credito)
    {{-- Modal: Registrar Pago --}}
    <div id="modalPago" class="modal-overlay" style="display: none;">
        <div class="modal modal-formulario modal-formulario--positivo" role="dialog" aria-labelledby="modal-pago-titulo">
            <div class="modal-header">
                <x-modal-icono tipo="pago" />
                <h3 class="modal-title" id="modal-pago-titulo">Registrar Pago</h3>
                <button type="button" class="modal-close" aria-label="Cerrar" onclick="document.getElementById('modalPago').style.display='none'">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form action="{{ route('creditos.pagos.store', $credito) }}" method="POST">
                @csrf
                <div class="modal-body">
                    @if($credito->cuota_pendiente)
                    <div class="alert alert-info">
                        <div class="alerta-contenido">
                        <strong>Cuota #{{ $credito->cuota_pendiente->numero_cuota }} — Sugerido:</strong>
                        ${{ number_format($credito->cuota_pendiente->saldo_por_pagar, 2) }}
                        @if((float)$credito->cuota_pendiente->mora > 0)
                            <br><span style="color: var(--danger-600);">
                                Incluye mora: ${{ number_format($credito->cuota_pendiente->mora, 2) }}
                                ({{ $credito->cuota_pendiente->dias_mora }} días × {{ number_format($credito->tasa_mora_mensual, 2) }}%/mes)
                            </span>
                        @endif
                        </div>
                    </div>
                    @endif

                    <div class="form-group">
                        <label class="form-label">Monto a Recibir ($)</label>
                        <input type="number" step="0.01" name="monto" class="form-input" required
                            value="{{ old('monto', number_format($credito->cuota_pendiente?->saldo_por_pagar ?? 0, 2, '.', '')) }}" min="0.01" max="999999999999.99">
                        @if($credito->calculo_interes === 'diario' || (float) $credito->tasa_interes_anual === 0.0)
                            <p class="form-hint">El excedente, después de cubrir la primera cuota pendiente y las cuotas exigibles, reduce el capital de las siguientes cuotas del mismo crédito.</p>
                        @endif
                    </div>
                    <div class="form-group">
                        <label class="form-label">Forma de Pago</label>
                        <select name="forma_pago" class="form-select" required>
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia Bancaria</option>
                            <option value="cheque">Cheque</option>
                            <option value="tarjeta">Tarjeta</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Referencia / Comprobante (Opcional)</label>
                        <input type="text" name="referencia" class="form-input" placeholder="Ej. REF-409182" maxlength="100">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('modalPago').style.display='none'">Cancelar</button>
                    <button type="submit" class="btn btn-success">Procesar Pago</button>
                </div>
            </form>
        </div>
    </div>

    @endcan

    {{-- Modal: Aprobar Crédito --}}
    @if($credito->estado === 'pendiente_aprobacion')
    <div id="modalAprobar" class="modal-overlay" style="display: none;">
        <div class="modal modal-formulario modal-formulario--positivo" role="dialog" aria-labelledby="modal-aprobar-titulo">
            <div class="modal-header">
                <x-modal-icono tipo="aprobacion" />
                <h3 class="modal-title" id="modal-aprobar-titulo">Aprobar Crédito {{ $credito->numero }}</h3>
                <button type="button" class="modal-close" aria-label="Cerrar" onclick="document.getElementById('modalAprobar').style.display='none'">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form action="{{ route('creditos.aprobar', $credito) }}" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="alert alert-info" style="margin-bottom: 1rem;">
                        Al aprobar, se generará automáticamente el plan de cuotas y el crédito quedará vigente.
                        La aprobación queda registrada con responsable, motivo y evidencia documental cuando corresponda.
                    </div>
                    <div class="form-group">
                        <label class="form-label">Motivo de Aprobación <span class="required">*</span></label>
                        <textarea name="motivo" class="form-input" rows="3" required minlength="10"
                            placeholder="Ej: Cliente presentó DUI, referencias verificadas, historial de pagos favorable..." maxlength="2000"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('modalAprobar').style.display='none'">Cancelar</button>
                    <button type="submit" class="btn btn-success">Confirmar aprobación</button>
                </div>
            </form>
        </div>
    </div>

    <div id="modalRechazar" class="modal-overlay" style="display: none;">
        <div class="modal modal-formulario modal-formulario--riesgo" role="dialog" aria-labelledby="modal-rechazar-titulo">
            <div class="modal-header">
                <x-modal-icono tipo="rechazo" />
                <h3 class="modal-title" id="modal-rechazar-titulo">Rechazar Crédito {{ $credito->numero }}</h3>
                <button type="button" class="modal-close" aria-label="Cerrar" onclick="document.getElementById('modalRechazar').style.display='none'">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <form action="{{ route('creditos.rechazar', $credito) }}" method="POST">
                @csrf
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label">Motivo de Rechazo <span class="required">*</span></label>
                        <textarea name="motivo" class="form-input" rows="3" required minlength="10"
                            placeholder="Ej: Documentación incompleta, referencias negativas, capacidad de pago insuficiente..." maxlength="2000"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-ghost" onclick="document.getElementById('modalRechazar').style.display='none'">Cancelar</button>
                    <button type="submit" class="btn btn-danger">Confirmar rechazo</button>
                </div>
            </form>
        </div>
    </div>
    @endif

</x-app-layout>
