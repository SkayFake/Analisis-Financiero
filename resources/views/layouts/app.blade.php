<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="El Tablazo — Gestión de mueblería y análisis financiero">

    <title>{{ $title ?? 'Dashboard' }} — El Tablazo</title>

    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon.png') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('imagenes/icono.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    <div class="erp-layout" x-data="{ sidebarCollapsed: false, sidebarMobile: false, relaxMode: false }" @keydown.escape.window="sidebarMobile = false">

        {{-- ═══════ SIDEBAR ═══════ --}}
        <aside class="sidebar"
               :class="{ 'collapsed': sidebarCollapsed, 'mobile-open': sidebarMobile }"
               id="sidebar" aria-label="Menú principal" @click="if ($event.target.closest('a')) sidebarMobile = false">

            {{-- Brand --}}
            <div class="sidebar-brand">
                <img src="{{ asset('imagenes/icono.png') }}" alt="El Tablazo"
                     class="sidebar-brand-icon sidebar-brand-img" aria-hidden="true"
                     style="object-fit: contain; padding: 2px;">
                <span class="sidebar-brand-text">El Tablazo<span class="brand-caption">Gestión de mueblería</span></span>
            </div>

            {{-- Navigation --}}
            <nav class="sidebar-nav" aria-label="Tareas de trabajo">

                {{-- Principal --}}
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Tu espacio de trabajo</div>
                    <a title="Panel general" href="{{ route('dashboard') }}"
                       class="sidebar-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
                                <rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Panel general</span>
                    </a>
                </div>

                {{-- Cuentas por Cobrar --}}
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Clientes y cobranza</div>

                    @can('clientes.view')
                    <a title="Clientes" href="{{ route('clientes.index') }}"
                       class="sidebar-link {{ request()->routeIs('clientes.*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                                <path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Clientes</span>
                    </a>
                    @endcan

                    <a title="Créditos" href="{{ route('creditos.index') }}"
                       class="sidebar-link {{ request()->routeIs('creditos.*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Créditos</span>
                        @php $creditosVencidos = \App\Models\Credito::vencidos()->count(); @endphp
                        @if($creditosVencidos > 0)
                            <span class="sidebar-link-badge">{{ $creditosVencidos }}</span>
                        @endif
                    </a>

                    @can('cobros.view')
                    <a title="Cobros" href="{{ route('cobros.dashboard') }}"
                       class="sidebar-link {{ request()->routeIs('cobros.dashboard') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 12V7H5a2 2 0 0 1 0-4h14v4"/><path d="M3 5v14a2 2 0 0 0 2 2h16v-5"/>
                                <path d="M18 12a2 2 0 0 0 0 4h4v-4Z"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Cobros</span>
                    </a>

                    <a title="Secuencia de Cobranza" href="{{ route('cobros.secuencia') }}"
                       class="sidebar-link {{ request()->routeIs('cobros.secuencia*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="9 18 15 12 9 6"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Secuencia de cobranza</span>
                    </a>

                    <a title="Notificaciones" href="{{ route('cobros.notificaciones') }}"
                       class="sidebar-link {{ request()->routeIs('cobros.notificaciones*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M22 17H2a3 3 0 0 0 3-3V9a7 7 0 0 1 14 0v5a3 3 0 0 0 3 3zm-8.27 4a2 2 0 0 1-3.46 0"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Notificaciones</span>
                    </a>
                    @endcan
                </div>

                @can('viewIncobrables', \App\Models\Credito::class)
                <div class="sidebar-section">
                    <a title="Cuentas incobrables" href="{{ route('incobrables.index') }}" class="sidebar-link {{ request()->routeIs('incobrables.*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon" aria-hidden="true">!</span>
                        <span class="sidebar-link-text">Cuentas incobrables</span>
                    </a>
                </div>
                @endcan

                {{-- Módulos Futuros --}}
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Ventas y existencias</div>

                    @can('inventario.view')
                    <a title="Inventarios" href="{{ route('inventario.dashboard') }}" class="sidebar-link {{ request()->routeIs('inventario.*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/>
                                <path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Inventarios</span>
                    </a>
                    @endcan

                    <a title="Facturación DTE" href="{{ route('facturacion.pos') }}" class="sidebar-link {{ request()->routeIs('facturacion.*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/>
                                <path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Facturación DTE</span>
                    </a>

                    @can('activos.view')
                    <a title="Activo Fijo" href="{{ route('activos-fijos.dashboard') }}" class="sidebar-link {{ request()->routeIs('activos-fijos.*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M2 20a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8l-7 5V8l-7 5V4a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Activo Fijo</span>
                    </a>
                    @endcan
                </div>

                {{-- Configuración --}}
                <div class="sidebar-section">
                    <div class="sidebar-section-title">Equipo y administración</div>

                    @can('viewAny', \App\Models\Vendedor::class)
                    <a title="Control de vendedores" href="{{ route('vendedores.index') }}" class="sidebar-link {{ request()->routeIs('vendedores.*') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                                <circle cx="9" cy="7" r="4"></circle>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Control de vendedores</span>
                    </a>
                    @endcan

                    @can('configuracion.manage')
                    <a title="Catálogos" href="{{ route('configuracion.catalogos') }}" class="sidebar-link {{ request()->routeIs('configuracion.catalogos') ? 'active' : '' }}">
                        <span class="sidebar-link-icon">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="3"></circle>
                                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                            </svg>
                        </span>
                        <span class="sidebar-link-text">Catálogos</span>
                    </a>
                    @endcan
                </div>
            </nav>

            {{-- Toggle Button --}}
            <div class="sidebar-toggle">
                <button class="sidebar-toggle-btn" @click="sidebarCollapsed = !sidebarCollapsed" title="Colapsar menú" aria-label="Alternar tamaño del menú" :aria-expanded="!sidebarCollapsed" aria-controls="sidebar">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m15 18-6-6 6-6"/>
                    </svg>
                </button>
            </div>
        </aside>

        <button x-cloak x-show="sidebarMobile" class="sidebar-backdrop" @click="sidebarMobile = false" aria-label="Cerrar menú"></button>

        {{-- ═══════ MAIN CONTENT ═══════ --}}
        <div class="erp-main" :class="{ 'sidebar-collapsed': sidebarCollapsed }">

            {{-- Header --}}
            <header class="header" :class="{ 'sidebar-collapsed': sidebarCollapsed }">
                <div class="header-left">
                    {{-- Mobile toggle --}}
                    <button class="header-btn" @click="sidebarMobile = !sidebarMobile"
                            style="display: none;" id="mobile-toggle" aria-label="Abrir menú" aria-controls="sidebar" :aria-expanded="sidebarMobile">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/>
                            <line x1="3" y1="18" x2="21" y2="18"/>
                        </svg>
                    </button>

                    {{-- Breadcrumbs --}}
                    <nav class="header-breadcrumbs">
                        <a href="{{ route('dashboard') }}">Inicio</a>
                        @if(isset($breadcrumbs))
                            @foreach($breadcrumbs as $crumb)
                                <span class="separator">/</span>
                                @if($loop->last)
                                    <span class="current">{{ $crumb['label'] }}</span>
                                @else
                                    <a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
                                @endif
                            @endforeach
                        @endif
                    </nav>
                </div>

                <div class="header-right">
                    <button type="button" class="relax-toggle" @click="if (relaxMode) { $refs.relaxDialog.close(); } else { relaxMode = true; $refs.relaxDialog.showModal(); $refs.relaxVideo.play().catch(() => {}); }" :aria-pressed="relaxMode" aria-controls="relax-dialog">
                        <span class="relax-toggle-icon" aria-hidden="true">☼</span>
                        <span>Modo relax</span>
                        <span class="relax-switch" :class="{ 'is-on': relaxMode }" aria-hidden="true"><span></span></span>
                    </button>
                    {{-- User Menu --}}
                    @auth
                    <div class="header-user">
                        <div class="header-avatar">
                            {{ strtoupper(substr(auth()->user()->name, 0, 2)) }}
                        </div>
                        <div>
                            <div class="header-user-name">{{ auth()->user()->name }}</div>
                            <div class="header-user-role">{{ auth()->user()->roles->first()?->name ?? 'Usuario' }}</div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" class="logout-form">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm">Salir</button>
                    </form>
                    @endauth
                </div>
            </header>

            {{-- Page Content --}}
            <main class="erp-content" id="contenido" tabindex="-1">
                {{-- Flash Messages --}}
                @if(session('success'))
                    <x-alerta-flash>{{ session('success') }}</x-alerta-flash>
                @endif

                @if(session('error'))
                    <x-alerta-flash tipo="danger">{{ session('error') }}</x-alerta-flash>
                @endif

                {{ $slot }}
            </main>
        </div>

        <dialog class="relax-dialog" id="relax-dialog" x-ref="relaxDialog" @cancel.prevent @close="relaxMode = false" aria-labelledby="relax-title">
            <div class="relax-dialog-header">
                <div>
                    <p class="relax-eyebrow">Pausa breve</p>
                    <h2 id="relax-title">Modo relax</h2>
                </div>
                <button type="button" class="relax-close" @click="$refs.relaxDialog.close()" aria-label="Cerrar Modo relax">&times;</button>
            </div>
            <video x-ref="relaxVideo" class="relax-video" src="{{ asset('imagenes/arma_maestra.mp4') }}" controls autoplay playsinline preload="auto">
                Tu navegador no puede reproducir este video.
            </video>
        </dialog>
    </div>

    {{-- Toast Container --}}
    <div class="toast-container" id="toast-container"></div>

    @livewireScripts
</body>
</html>
