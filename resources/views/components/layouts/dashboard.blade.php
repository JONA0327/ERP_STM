@php
    // Menú: clave de la sección => [título, trazos del ícono]. Las rutas salen de esta misma lista (routes/web.php).
    $menu = [
        'inicio' => ['Inicio', '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>'],
        'inventario' => ['Inventario', '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>', [
            'productos' => ['Productos', '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/>'],
            'existencias' => ['Existencias', '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>'],
        ]],
        'almacenes' => ['Almacenes', '<polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/>'],
        'catalogos' => ['Catálogos', '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>', [
            'proveedores' => ['Proveedores', '<rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/>'],
            'clientes' => ['Clientes', '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
            'agentes' => ['Agentes', '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><polyline points="17 11 19 13 23 9"/>'],
        ]],
        'compras' => ['Compras', '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>'],
        'ensambles' => ['Ensambles', '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>', [
            'recetas' => ['Recetas de ensamble', '<circle cx="12" cy="12" r="3"/><path d="M12 1v4M12 19v4M4.22 4.22l2.83 2.83M16.95 16.95l2.83 2.83M1 12h4M19 12h4M4.22 19.78l2.83-2.83M16.95 7.05l2.83-2.83"/>'],
            'consultar-ensambles' => ['Consultar ensambles', '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>'],
        ]],
    ];
    $administracion = [
        'roles' => ['Roles y Permisos', '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>'],
        'auditoria' => ['Auditoría', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>'],
        'usuarios' => ['Usuarios', '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>'],
        'eliminados' => ['Eliminados', '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>'],
    ];
    // Las secciones sin construir solo las ve el Superadministrador; Administración, quien tenga permiso.
    $grupos = ['Menú' => Gate::allows('superadmin') ? $menu : ['inicio' => $menu['inicio']]];
    $deInventario = array_filter($menu['inventario'][2], fn ($clave) => Gate::allows("inventario.$clave.ver"), ARRAY_FILTER_USE_KEY);
    if (! Gate::allows('superadmin') && $deInventario) {
        $grupos['Menú']['inventario'] = [...array_slice($menu['inventario'], 0, 2), $deInventario];
    }
    $deCatalogos = array_filter($menu['catalogos'][2], fn ($clave) => Gate::allows("catalogos.$clave.ver"), ARRAY_FILTER_USE_KEY);
    if (! Gate::allows('superadmin') && $deCatalogos) {
        $grupos['Menú']['catalogos'] = [...array_slice($menu['catalogos'], 0, 2), $deCatalogos];
    }
    $permitidas = array_filter($administracion, fn ($clave) => Gate::allows("acceso.$clave.ver"), ARRAY_FILTER_USE_KEY);
    if ($permitidas) {
        $grupos['Administración'] = $permitidas;
    }
    $actual = $seccion ?? request()->route('seccion', 'inicio');
@endphp
<!doctype html>
<html lang="es">
<head>
    <title>ERP STM</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="{{ asset('images/logo.png') }}">
    <link rel="stylesheet" href="{{ asset('dash-assets/css/fonts.css') }}">
    <link rel="stylesheet" href="{{ asset('dash-assets/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('dash-assets/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('dash-assets/css/icofont.min.css') }}">
    <link rel="stylesheet" href="{{ asset('dash-assets/css/style.css') }}">

    <style>
        {{-- Logo real de TRAMEC expandido -- es horizontal (no una marca cuadrada), así
             que no entra en el riel colapsado de 80px: se oculta ahí nomás (queda el
             botón de expandir solo) hasta que haya una versión cuadrada del logo. --}}
        .logo-wrapper { transition: width .3s, padding .3s; }
        .logo-wrapper .admin-logo { display: flex; align-items: center; gap: 12px; text-align: left; overflow: hidden; }
        .logo-wrapper .brand-logo-full {
            max-width: 168px;
            width: 100%;
            height: auto;
        }
        body.mini-sidebar .logo-wrapper { width: 80px; padding: 10px 0; justify-content: center; }
        body.mini-sidebar .logo-wrapper .admin-logo { gap: 0; }
        body.mini-sidebar .logo-wrapper .logo-full-text { display: none; }

        {{-- El tema original no trae fondo oscuro para el menú móvil: "mini-sidebar" en pantallas
             angostas (<1199px) abre el sidebar ENCIMA del contenido (a diferencia de escritorio,
             donde esa misma clase lo encoge a solo iconos), y sin backdrop se veía el contenido
             asomando al lado, encimado y sin forma clara de cerrarlo. --}}
        .sidebar-backdrop { display: none; }
        @media (max-width: 1199px) {
            .sidebar-backdrop {
                display: block;
                position: fixed;
                inset: 0;
                background: rgba(17, 24, 39, .55);
                z-index: 8; /* debajo del sidebar (9) y el header (99), encima del contenido */
                /* El sidebar tarda 0.3s en deslizarse (ver .sidebar-wrapper en style.css) --
                   sin este mismo fade, el fondo aparecía de golpe mientras el menú todavía
                   estaba a medio abrir, un instante que se veía roto/a medio cargar. */
                opacity: 0;
                visibility: hidden;
                transition: opacity 0.3s ease, visibility 0.3s ease;
            }
            body.mini-sidebar .sidebar-backdrop {
                opacity: 1;
                visibility: visible;
            }
            /* Botón hamburguesa un poco más chico y liviano en móvil. */
            .toggle-btn span { width: 20px; }
            .toggle-btn span:before { width: 14px; top: -6px; }
            .toggle-btn span:after { width: 17px; bottom: -6px; }

            {{-- El sidebar en móvil arranca 80px más abajo (debajo del header, ver
                 "top: 80px" en style.css) pero seguía midiendo height:100vh -- se pasaba
                 80px del viewport real y la tarjeta de perfil (al fondo) quedaba fuera de
                 vista sin hacer scroll. --}}
            {{-- height:100vh no era lo que ganaba -- era "min-height:100%" (100% del
                 viewport para un position:fixed = altura completa), que le gana a
                 cualquier height más chico que se intente poner. Hay que bajar los dos
                 a la vez para que el sidebar no se pase 80px del viewport real. --}}
            .sidebar-wrapper { height: auto !important; min-height: 0 !important; bottom: 0; }
            {{-- El tema original le agrega 80px de padding abajo del menú en móvil (pensado
                 para cuando no había nada más debajo) -- con la tarjeta de perfil nueva esto
                 la empujaba fuera de la vista, de nuevo obligando a scrollear para verla. --}}
            .side-menu-wrap ul.main-menu { padding-bottom: 8px; }
        }

        {{-- Pulido del sidebar: mismo color de marca (--secondary de fondo, --primary de acento),
             pero con mejor spacing, un indicador de sección activa que sí funciona (el CSS del
             tema original espera la clase "active" en el <li>, pero acá va en el <a> — con estas
             reglas propias, apuntadas directo a "a.active", no hace falta tocar el markup de cada
             link ni pelear con el CSS viejo) y transiciones suaves en el hover. --}}
        .side-menu-wrap ul.main-menu { padding-top: 8px; }
        .menu-section-label {
            display: block;
            margin: 8px 22px 6px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, .38);
        }
        .side-menu-wrap ul.main-menu li { margin: 3px 12px; width: calc(100% - 24px); }
        .side-menu-wrap ul.main-menu li > a {
            display: flex;
            align-items: center;
            border-radius: 10px;
            padding: 8px 14px;
            color: rgba(255, 255, 255, .72);
            transition: background-color .18s ease, color .18s ease;
        }
        .side-menu-wrap ul.main-menu li > a:before { display: none; }
        {{-- Insignia cuadrada redondeada alrededor de cada ícono, como en el diseño de
             referencia -- en vez de un ícono suelto, así resalta más y da más jerarquía
             visual sin cambiar la paleta (fondo sutil translúcido, azul de marca si
             está activo). --}}
        .side-menu-wrap ul.main-menu li > a .icon-menu {
            flex-shrink: 0;
            width: 32px;
            height: 32px;
            margin-right: 14px;
            border-radius: 8px;
            background: rgba(255, 255, 255, .06);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background-color .18s ease;
        }
        .side-menu-wrap ul.main-menu li > a .icon-menu svg { stroke: rgba(255, 255, 255, .72); transition: stroke .18s ease; }
        .side-menu-wrap ul.main-menu li > a .menu-chevron {
            margin-left: auto;
            flex-shrink: 0;
            opacity: 0;
            stroke: rgba(255, 255, 255, .72);
            transition: opacity .18s ease;
        }
        .side-menu-wrap ul.main-menu li > a:hover {
            background: rgba(255, 255, 255, .06);
            color: var(--white);
        }
        .side-menu-wrap ul.main-menu li > a:hover .icon-menu { background: rgba(255, 255, 255, .1); }
        .side-menu-wrap ul.main-menu li > a:hover .icon-menu svg { stroke: var(--white); }
        .side-menu-wrap ul.main-menu li > a:hover .menu-chevron { opacity: .5; }
        .side-menu-wrap ul.main-menu li > a.active {
            background: rgba(255, 255, 255, .18);
            color: var(--white);
            font-weight: 600;
        }
        .side-menu-wrap ul.main-menu li > a.active .icon-menu { background: var(--primary); }
        .side-menu-wrap ul.main-menu li > a.active .icon-menu svg { stroke: var(--white); }
        .side-menu-wrap ul.main-menu li > a.active .menu-chevron { opacity: 1; stroke: var(--primary); }

        {{-- Colapsado (solo iconos): sin esto el ícono queda pegado a la izquierda del
             riel angosto (el padding original asume que al lado hay texto) en vez de
             centrado en el ancho de 80px. --}}
        @media (min-width: 1199px) {
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap ul.main-menu li > a {
                justify-content: center;
                align-items: center;
                padding: 0;
                width: 44px;
                height: 44px;
                margin: 0 auto;
                border-radius: 50%;
            }
            {{-- El tema le pone al ícono una caja fija de 35px (para el modo con texto),
                 pero el SVG mide 20px y queda pegado a la izquierda de esa caja en vez de
                 centrado -- por eso se veía corrido a la izquierda del círculo. La
                 insignia cuadrada (fondo, radio) tampoco tiene sentido acá -- el link
                 entero ya ES el círculo, iría una forma anidada dentro de otra. --}}
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap ul.main-menu li > a .icon-menu {
                margin-right: 0;
                width: auto;
                height: auto;
                background: transparent !important;
                display: flex;
                justify-content: center;
            }
            body.mini-sidebar:not(.sidebar-hover) .menu-section-label,
            body.mini-sidebar:not(.sidebar-hover) .menu-chevron {
                display: none;
            }
            {{-- El acento activo era una barra a la izquierda (pensada para un link
                 ancho): en un círculo se ve como una muesca rara, así que colapsado
                 el estado activo se marca solo con el fondo/color, sin la barra. --}}
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap ul.main-menu li > a.active {
                box-shadow: none;
            }

            {{-- El botón de colapsar/expandir vive DENTRO del sidebar (acá abajo), no en
                 el header -- en escritorio el de siempre (header) se oculta siempre,
                 haya o no colapsado. Sigue existiendo para MÓVIL, donde el sidebar
                 arranca oculto del todo y no hay otra forma de abrirlo. --}}
            .toggle-btn-header { display: none; }

            {{-- Botón para EXPANDIR, redondo y del mismo color que los íconos del menú --
                 solo visible colapsado. --}}
            .toggle-btn-rail { display: none; }
            body.mini-sidebar:not(.sidebar-hover) .toggle-btn-rail {
                {{-- position:relative + el svg centrado con position:absolute, NO
                     flexbox: con display:flex el <svg> colapsaba a width:0 pese a
                     tener width:16px explícito (un bug de Chromium al resolver el
                     tamaño de un <svg> como flex-item; con position no aplica). --}}
                display: block;
                position: relative;
                width: 32px;
                height: 32px;
                margin: 8px auto 4px;
                border-radius: 50%;
                border: 1px solid rgba(255, 255, 255, .24);
                background: transparent;
                color: rgba(255, 255, 255, .72);
                transition: background-color .18s ease, color .18s ease;
            }
            body.mini-sidebar:not(.sidebar-hover) .toggle-btn-rail:hover {
                background: rgba(255, 255, 255, .08);
                color: var(--white);
            }
            body.mini-sidebar:not(.sidebar-hover) .toggle-btn-rail svg {
                position: absolute;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                width: 16px;
                height: 16px;
            }

            {{-- Botón para COLAPSAR, mismo estilo redondo -- vive en el logo (que ya es
                 position:relative, ver style.css .logo-wrapper), solo visible expandido. --}}
            .toggle-btn-expanded { display: none; }
            body:not(.mini-sidebar) .toggle-btn-expanded {
                display: block;
                position: absolute;
                top: 50%;
                right: 16px;
                transform: translateY(-50%);
                width: 32px;
                height: 32px;
                border-radius: 50%;
                border: 1px solid rgba(255, 255, 255, .24);
                background: transparent;
                color: rgba(255, 255, 255, .72);
                transition: background-color .18s ease, color .18s ease;
            }
            body:not(.mini-sidebar) .toggle-btn-expanded:hover {
                background: rgba(255, 255, 255, .08);
                color: var(--white);
            }
            body:not(.mini-sidebar) .toggle-btn-expanded svg {
                position: absolute;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                width: 16px;
                height: 16px;
            }
        }

        {{-- Título de la sección actual en el header (ver $currentSectionTitle más abajo):
             reemplaza al ".page-title-wrapper" que quedaba siempre vacío arriba del
             contenido. El header es blanco (no navy -- ver .header-right en style.css,
             así se ve el tema siempre), por eso el texto va oscuro, no blanco. --}}
        .header-estado { display: flex; align-items: center; padding: 0 24px; font-size: 12px; color: var(--muted, #6c757d); white-space: nowrap; }
        .header-estado a { color: inherit; }
        @media (max-width: 767px) { .header-estado { display: none; } }
        .header-section-title {
            margin: 0 0 0 18px;
            padding-left: 18px;
            border-left: 1px solid rgba(0, 0, 0, .1);
            font-size: 16px;
            font-weight: 600;
            color: var(--secondary);
            white-space: nowrap;
        }
        @media (max-width: 575px) {
            .header-section-title { display: none; }
        }
        @media (min-width: 1199px) {
            {{-- Sin el botón de colapsar al lado (se movió al sidebar), el margen/línea
                 de separación ya no tiene sentido -- solo un poco de aire a la izquierda. --}}
            .header-section-title { margin-left: 0; padding-left: 24px; border-left: none; }
        }

        {{-- Tarjeta de usuario al fondo del sidebar (estilo de la referencia), en vez de
             solo un avatar en el header -- mismos colores de marca. .sidebar-wrapper pasa
             a ser flex-column y .side-menu-wrap crece (flex:1) para empujarla siempre
             al fondo, sin importar cuántos items tenga el menú. --}}
        .sidebar-wrapper { display: flex; flex-direction: column; }
        .side-menu-wrap { flex: 1 1 auto; }
        .sidebar-profile-card {
            flex-shrink: 0;
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 8px 12px 16px;
            padding: 10px;
            border-top: 1px solid rgba(255, 255, 255, .1);
            padding-top: 16px;
        }
        .sidebar-profile-link {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
            flex: 1;
            color: var(--white);
        }
        .sidebar-profile-link:hover { color: var(--white); opacity: .85; }
        .sidebar-profile-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--primary);
            color: var(--white);
            font-size: 13px;
            font-weight: 700;
            overflow: hidden;
        }
        .sidebar-profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .sidebar-profile-info { min-width: 0; overflow: hidden; }
        .sidebar-profile-name {
            display: block;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-profile-email {
            display: block;
            font-size: 11px;
            color: rgba(255, 255, 255, .5);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-profile-logout {
            flex-shrink: 0;
            width: 30px;
            height: 30px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: rgba(255, 255, 255, .5);
            transition: background-color .18s ease, color .18s ease;
        }
        .sidebar-profile-logout:hover { background: rgba(255, 255, 255, .08); color: var(--white); }
        @media (min-width: 1199px) {
            body.mini-sidebar:not(.sidebar-hover) .sidebar-profile-card {
                justify-content: center;
                padding: 16px 0 0;
                margin: 8px 0 16px;
            }
            {{-- El tema le pone padding-left:30px a CUALQUIER <a> del sidebar colapsado
                 (pensado para los links del menú, ver "a" genérico en style.css) -- acá
                 empujaba el avatar fuera de centro, se anula. --}}
            body.mini-sidebar:not(.sidebar-hover) .sidebar-profile-link { flex: 0 0 auto; padding-left: 0 !important; }
            body.mini-sidebar:not(.sidebar-hover) .sidebar-profile-info,
            body.mini-sidebar:not(.sidebar-hover) .sidebar-profile-logout {
                display: none;
            }
        }
    
        .logo-wrapper .brand-logo-full { width: 52px; height: 52px; border-radius: 50%; }
        .logo-wrapper .brand-name { color: #fff; font-weight: 700; font-size: 17px; white-space: nowrap; }
        body.mini-sidebar:not(.sidebar-hover) .logo-wrapper .brand-name { display: none; }
        /* Menú naranja y blanco: sobre naranja, los grises translúcidos se pierden y el activo va en blanco. */
        .sidebar-wrapper, .logo-wrapper { background: var(--primary); }
        .menu-section-label, .sidebar-profile-email { color: #fff; }
        .side-menu-wrap ul.main-menu li > a, .side-menu-wrap ul.main-menu li > a .icon-menu svg { color: #fff; stroke: #fff; }
        .side-menu-wrap ul.main-menu li > a .icon-menu { background: rgba(255, 255, 255, .18); }
        .side-menu-wrap ul.main-menu li > a.active { background: #fff; color: var(--primary); }
        .side-menu-wrap ul.main-menu li > a.active .icon-menu { background: var(--primary); }
        .sidebar-profile-avatar { background: #fff; color: var(--primary); }
        .sidebar-profile-logout { color: #fff; }
        .side-menu-wrap summary { display: flex; align-items: center; border-radius: 10px; padding: 8px 14px; color: #fff; font-weight: 500; cursor: pointer; list-style: none; }
        .side-menu-wrap summary::-webkit-details-marker { display: none; }
        .side-menu-wrap summary::after { content: '▾'; margin-left: auto; }
        .side-menu-wrap details[open] > summary::after { content: '▴'; }
        .side-menu-wrap summary .icon-menu { flex-shrink: 0; width: 32px; height: 32px; margin-right: 14px; border-radius: 8px; background: rgba(255, 255, 255, .18); display: flex; align-items: center; justify-content: center; }
        .side-menu-wrap summary .icon-menu svg { width: 20px; height: 20px; }
        .side-menu-wrap ul.submenu { padding-left: 14px; }
        .side-menu-wrap ul.submenu li { margin: 3px 0; width: 100%; }
        .sidebar-wrapper { height: 100vh; }
        .sidebar-wrapper .side-menu-wrap { flex: 1 1 0; min-height: 0; height: auto; overflow-y: auto; overflow-x: hidden;
            /* Sin esto el tema pinta una pista celeste sobre el naranja. */
            scrollbar-width: thin; scrollbar-color: rgba(255, 255, 255, .45) transparent; }
        /* Riel colapsado: todos los accesos son el mismo círculo de 44px, y el activo conserva su icono visible. */
        @media (min-width: 1199px) {
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap summary { justify-content: center; padding: 8px 0; }
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap summary .icon-menu { margin: 0; }
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap summary .menu-text,
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap ul.submenu .menu-text,
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap summary::after { display: none; }
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap ul.submenu { padding-left: 0; }
            body.mini-sidebar:not(.sidebar-hover) .logo-wrapper .admin-logo { justify-content: center; width: 100%; padding: 0 !important; }
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap summary { width: 44px; height: 44px; margin: 0 auto; padding: 0; border-radius: 50%; }
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap summary .icon-menu { background: transparent; }
            body.mini-sidebar:not(.sidebar-hover) .side-menu-wrap ul.main-menu li > a.active .icon-menu svg { color: var(--primary); stroke: var(--primary); }
        }
        /* Un solo diseño para las ventanas de confirmación (componente dialogo). */
        .ventana { text-align: left; white-space: normal; width: min(28rem, calc(100% - 2rem)); padding: 1.5rem; border: 0; border-radius: 12px; box-shadow: 0 1rem 3rem rgba(0, 0, 0, .25); }
        .ventana::backdrop { background: rgba(17, 24, 39, .55); }
        .ventana-acciones { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .5rem; margin-top: 1.25rem; }
        .ventana-acciones .btn { margin: 0; }
        .ventana-acciones .btn-light, .ventana-acciones .btn-light:hover { color: #212529 !important; }
    </style>
</head>
<body>
    <script>
        {{-- Restaura el colapsado guardado (ver observer al final del body) solo en escritorio:
             en móvil "mini-sidebar" abre el menú como overlay, así que arrancar con esa clase
             puesta taparía la pantalla apenas se carga la página. --}}
        try {
            if (window.innerWidth >= 1199 && localStorage.getItem('stm_sidebar_collapsed') === '1') {
                document.body.classList.add('mini-sidebar');
            }
        } catch (e) {}
    </script>

    <div class="loader">
        <div class="spinner"><img src="{{ asset('dash-assets/images/loader.gif') }}" alt=""></div>
    </div>

    <div class="page-wrapper">
        <header class="header-wrapper main-header">
            <div class="header-inner-wrapper">
                <div class="header-right">
                    <div class="header-left">
                        <div class="header-links">
                            <a href="javascript:void(0);" class="toggle-btn toggle-btn-header" aria-label="Abrir menú"><span></span></a>
                        </div>
                        <h1 class="header-section-title">{{ ($menu + $administracion + array_merge(...array_column($menu, 2)))[$actual][0] }}</h1>
                    </div>
                </div>
            </div>
        </header>

        <aside class="sidebar-wrapper">
            <div class="logo-wrapper">
                <a href="{{ route('dashboard') }}" class="admin-logo">
                    <img src="{{ asset('images/logo.png') }}" alt="STM team" class="brand-logo-full">
                    <span class="brand-name">ERP STM</span>
                </a>

                {{-- Para colapsar: solo visible expandido (ver .toggle-btn-expanded más
                     arriba). El de expandir (.toggle-btn-rail) vive más abajo, debajo del
                     logo, porque acá ya no hay lugar cuando el sidebar está angosto. --}}
                <a href="javascript:void(0);" class="toggle-btn toggle-btn-expanded" aria-label="Colapsar menú">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="15 18 9 12 15 6"></polyline>
                    </svg>
                </a>
            </div>

            {{-- Para volver a expandir sin ir hasta el header: solo visible con el
                 sidebar colapsado (ver .toggle-btn-rail más arriba). --}}
            <a href="javascript:void(0);" class="toggle-btn toggle-btn-rail" aria-label="Expandir menú">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none"
                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="9 18 15 12 9 6"></polyline>
                </svg>
            </a>

            <div class="side-menu-wrap">
                @foreach ($grupos as $grupo => $opciones)
                <span class="menu-section-label">{{ $grupo }}</span>
                <ul class="main-menu">
                    @foreach ($opciones as $clave => $opcion)
                    @if (isset($opcion[2]))
                    <li>
                        <details @if (isset($opcion[2][$actual])) open @endif>
                            <summary>
                                <span class="icon-menu feather-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $opcion[1] !!}</svg>
                                </span>
                                <span class="menu-text">{{ $opcion[0] }}</span>
                            </summary>
                            <ul class="submenu">
                                @foreach ($opcion[2] as $subclave => $sub)
                                    @include('partials.enlace-menu', ['clave' => $subclave, 'opcion' => $sub, 'ruta' => 'seccion'])
                                @endforeach
                            </ul>
                        </details>
                    </li>
                    @else
                        @include('partials.enlace-menu', ['ruta' => $grupo === 'Menú' ? 'seccion' : 'administracion'])
                    @endif
                    @endforeach
                </ul>
                @endforeach
            </div>

            <div class="sidebar-profile-card">
                <a class="sidebar-profile-link" href="{{ route('password.cambiar') }}">
                    <span class="sidebar-profile-avatar">{{ mb_strtoupper(mb_substr(Auth::user()->name, 0, 1)) }}</span>
                    <span class="sidebar-profile-info">
                        <span class="sidebar-profile-name">{{ Auth::user()->name }}</span>
                        <span class="sidebar-profile-email">{{ Auth::user()->email }}</span>
                        <span class="sidebar-profile-email"><u>Cambiar contraseña</u></span>
                    </span>
                </a>
                <a href="javascript:void(0);" class="sidebar-profile-logout" title="Cerrar sesión"
                    onclick="event.preventDefault();document.getElementById('logout-form').submit();">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <polyline points="16 17 21 12 16 7"></polyline>
                        <line x1="21" y1="12" x2="9" y2="12"></line>
                    </svg>
                </a>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" style="display: none;">
                    @csrf
                </form>
            </div>
        </aside>

        <div class="sidebar-backdrop"></div>

        <div class="page-wrapper">
            <div class="main-content">
                {{ $slot }}

                <div class="ad-footer-btm">
                    <p>Copyright {{ date('Y') }} © Todos los Derechos Reservados.</p>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('dash-assets/js/jquery.min.js') }}"></script>
    <script src="{{ asset('dash-assets/js/popper.min.js') }}"></script>
    <script src="{{ asset('dash-assets/js/bootstrap.min.js') }}"></script>
    <script src="{{ asset('dash-assets/js/custom.js') }}"></script>
    <script>
        {{-- custom.js (del template) es quien de verdad alterna la clase "mini-sidebar" al
             hacer clic en .toggle-btn; acá solo observamos ese cambio para recordarlo en
             localStorage (nada más en escritorio, donde esa clase sí significa "colapsado") y
             para cerrar el menú overlay en móvil al tocar fuera o al elegir una sección. --}}
        try {
            new MutationObserver(function () {
                if (window.innerWidth >= 1199) {
                    localStorage.setItem(
                        'stm_sidebar_collapsed',
                        document.body.classList.contains('mini-sidebar') ? '1' : '0'
                    );
                }
            }).observe(document.body, { attributes: true, attributeFilter: ['class'] });

            var closeMobileMenu = function () {
                if (window.innerWidth < 1199) {
                    document.body.classList.remove('mini-sidebar');
                }
            };
            document.querySelector('.sidebar-backdrop').addEventListener('click', closeMobileMenu);
            document.querySelectorAll('.sidebar-wrapper .main-menu a').forEach(function (link) {
                link.addEventListener('click', closeMobileMenu);
            });
        } catch (e) {}
    </script>
</body>
</html>
