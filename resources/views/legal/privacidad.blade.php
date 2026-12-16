@extends('layouts.app')

@section('title', 'Aviso de Privacidad | Software Technologies')
@section('meta_description', 'Aviso de Privacidad integral de Software Technologies conforme a la Ley Federal de Protección de Datos Personales en Posesión de los Particulares (LFPDPPP).')

@section('content')
<div class="container py-5" style="max-width: 900px; margin-top: 80px;">
    <div class="p-4 p-md-5 rounded-4 shadow-lg" style="background: rgba(15, 23, 42, 0.75); border: 1px solid rgba(255, 255, 255, 0.08); backdrop-filter: blur(16px);">
        
        <div class="d-flex align-items-center gap-3 mb-4 border-bottom border-secondary border-opacity-25 pb-3">
            <div class="d-flex align-items-center justify-content-center rounded-3" style="width: 48px; height: 48px; background: rgba(6, 182, 212, 0.15); border: 1px solid rgba(6, 182, 212, 0.3); color: #06b6d4; font-size: 1.3rem;">
                <i class="fas fa-user-shield"></i>
            </div>
            <div>
                <h1 class="h3 fw-bold text-white mb-1">Aviso de Privacidad Integral</h1>
                <p class="text-muted small mb-0 font-mono">Última actualización: {{ date('F Y') }} &bull; Cumplimiento LFPDPPP</p>
            </div>
        </div>

        <div class="legal-content text-light" style="line-height: 1.8; font-size: 0.95rem; color: #cbd5e1 !important;">
            <p>
                <strong>Software Technologies</strong> (en adelante "Software Tech" o "Nosotros"), con domicilio de operaciones en los Estados Unidos Mexicanos y portal web accesible conforme a la infraestructura corporativa de la empresa, es el responsable del uso y protección de sus datos personales en estricto cumplimiento con la <strong>Ley Federal de Protección de Datos Personales en Posesión de los Particulares (LFPDPPP)</strong> y su Reglamento.
            </p>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-database me-2"></i>1. Datos Personales que Recabamos</h5>
            <p>Para las finalidades establecidas en el presente aviso, podemos recabar las siguientes categorías de datos personales:</p>
            <ul>
                <li><strong>Datos de Identificación y Contacto:</strong> Nombre corporativo o comercial, nombre del representante o enlace técnico, correo electrónico empresarial y número telefónico de contacto.</li>
                <li><strong>Datos Operativos y de Proyecto:</strong> Requerimientos de arquitectura de software, diagramas, especificaciones técnicas y trazabilidad de entregables dentro del Portal de Clientes.</li>
                <li><strong>Datos de Facturación y Comprobantes de Pago:</strong> Comprobantes de transferencia electrónica interbancaria (SPEI), montos pagados, folios de rastreo y, en su caso, datos fiscales (RFC y constancia de situación fiscal) para la debida comprobación administrativa.</li>
            </ul>
            <p class="small text-warning" style="background: rgba(234, 179, 8, 0.08); padding: 10px 14px; border-left: 3px solid #eab308; border-radius: 4px;">
                <i class="fas fa-info-circle me-1"></i> Software Tech <strong>NO</strong> almacena ni procesa números de tarjetas bancarias, CVV o credenciales de PayPal en servidores propios. Los pagos en línea se delegan directamente a pasarelas externas certificadas PCI-DSS Nivel 1 (<strong>Stripe</strong> y <strong>PayPal</strong>), quienes procesan la transacción bajo sus propios avisos de privacidad y seguridad, compartiendo únicamente el identificador de transacción, estado de pago y monto acreditado.
            </p>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-bullseye me-2"></i>2. Finalidades del Tratamiento de Datos</h5>
            <p>Los datos personales que recopilamos son utilizados para las siguientes finalidades primarias y necesarias:</p>
            <ol>
                <li>Proveer servicios de consultoría técnica, diseño de arquitecturas de software, desarrollo a medida y auditorías de seguridad.</li>
                <li>Gestionar el acceso, alta y autenticación de usuarios autorizados dentro del <em>Portal de Clientes</em>.</li>
                <li>Documentar el avance de proyectos mediante hitos (milestones), aprobación formal de entregables y gestión de cambios.</li>
                <li>Verificar y conciliar las liquidaciones financieras de hitos contractuales.</li>
                <li>Garantizar la seguridad operativa y mantener bitácoras de auditoría de accesos y transacciones.</li>
            </ol>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-lock me-2"></i>3. Medidas de Seguridad y Protección</h5>
            <p>
                Software Tech implementa medidas de seguridad técnicas, administrativas y físicas de estándar de la industria para proteger sus datos contra daño, pérdida, alteración, destrucción o uso no autorizado. Estas incluyen cifrado en tránsito SSL/TLS (HTTPS), autenticación de dos factores (2FA TOTP), control estricto de roles de acceso (RBAC) y arquitectura con redundancia de base de datos.
            </p>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-hand-paper me-2"></i>4. Derechos ARCO (Acceso, Rectificación, Cancelación y Oposición)</h5>
            <p>
                Usted o su representante legal tienen derecho a conocer qué datos personales tenemos de usted, para qué los utilizamos y las condiciones del uso que les damos (Acceso); solicitar la corrección de su información en caso de que esté desactualizada, sea inexacta o incompleta (Rectificación); que la eliminemos de nuestros registros cuando considere que no está siendo utilizada adecuadamente (Cancelación); así como oponerse al uso de sus datos para fines específicos (Oposición).
            </p>
            <p>
                Para ejercer cualquiera de sus derechos ARCO, puede enviar una solicitud por escrito a través de los canales oficiales de soporte o directamente a nuestro correo de enlace operativo indicando su nombre, proyecto asignado y el derecho que desea ejercer.
            </p>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-sync-alt me-2"></i>5. Modificaciones al Aviso de Privacidad</h5>
            <p>
                Nos reservamos el derecho de efectuar en cualquier momento modificaciones o actualizaciones al presente Aviso de Privacidad, para la atención de novedades legislativas o políticas internas. Cualquier modificación estará disponible de manera pública en este mismo apartado de la plataforma.
            </p>
        </div>

        <div class="mt-5 pt-3 border-top border-secondary border-opacity-25 text-center">
            <a href="{{ route('home') }}" class="btn btn-outline-info font-mono px-4 py-2" style="border-radius: 8px;">
                <i class="fas fa-arrow-left me-2"></i> Regresar al Inicio
            </a>
        </div>

    </div>
</div>
@endsection
