@extends('layouts.app')

@section('title', 'Términos y Condiciones de Servicio | Software Technologies')
@section('meta_description', 'Términos y condiciones de prestación de servicios tecnológicos, desarrollo de software y uso del portal de Software Technologies.')

@section('content')
<div class="container py-5" style="max-width: 900px; margin-top: 80px;">
    <div class="p-4 p-md-5 rounded-4 shadow-lg" style="background: rgba(15, 23, 42, 0.75); border: 1px solid rgba(255, 255, 255, 0.08); backdrop-filter: blur(16px);">
        
        <div class="d-flex align-items-center gap-3 mb-4 border-bottom border-secondary border-opacity-25 pb-3">
            <div class="d-flex align-items-center justify-content-center rounded-3" style="width: 48px; height: 48px; background: rgba(6, 182, 212, 0.15); border: 1px solid rgba(6, 182, 212, 0.3); color: #06b6d4; font-size: 1.3rem;">
                <i class="fas fa-file-contract"></i>
            </div>
            <div>
                <h1 class="h3 fw-bold text-white mb-1">Términos y Condiciones de Servicio</h1>
                <p class="text-muted small mb-0 font-mono">Marco Operativo y Comercial &bull; Software Technologies</p>
            </div>
        </div>

        <div class="legal-content text-light" style="line-height: 1.8; font-size: 0.95rem; color: #cbd5e1 !important;">
            <p>
                Los presentes Términos y Condiciones regulan la relación comercial, la prestación de servicios profesionales de desarrollo e ingeniería de software y el uso de la plataforma digital provista por <strong>Software Technologies</strong> ("Software Tech"). Al solicitar servicios, activar una cuenta o interactuar con el portal, el cliente declara aceptar estos términos.
            </p>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-tasks me-2"></i>1. Modelo de Ejecución por Hitos (Milestones)</h5>
            <p>
                Los proyectos contratados con Software Tech se ejecutan bajo una metodología estructurada de entregables e hitos verificables:
            </p>
            <ul>
                <li>Cada hito define objetivos técnicos específicos, fecha estimada de entrega y valor económico pactado.</li>
                <li>Al publicarse un entregable en el Portal de Clientes, el cliente cuenta con un periodo de revisión para validar su conformidad o solicitar ajustes específicos documentados en la plataforma.</li>
                <li>La aprobación formal (<em>Sign-off</em>) de un hito ratifica la aceptación del entregable y autoriza el inicio de la siguiente fase del proyecto.</li>
            </ul>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-money-bill-wave me-2"></i>2. Políticas de Liquidación, Pasarelas de Pago y Facturación</h5>
            <p>
                Las liquidaciones de hitos (esquema 50% anticipo / 50% finiquito o calendario pactado en el portal) pueden efectuarse a elección del cliente mediante:
            </p>
            <ul>
                <li><strong>Transferencia Electrónica (SPEI):</strong> A las cuentas oficiales mostradas en el Portal de Clientes, adjuntando el comprobante bancario para su conciliación administrativa.</li>
                <li><strong>Stripe (Tarjeta de Crédito o Débito):</strong> Procesamiento cifrado mediante Stripe Checkout con validación 3D Secure y acreditación automática al confirmarse el cobro.</li>
                <li><strong>PayPal:</strong> Autorización mediante cuenta PayPal o tarjetas vinculadas en el entorno oficial de PayPal, con acreditación automática tras la captura exitosa de la orden.</li>
            </ul>
            <p>
                Una vez liquidado el hito, la plataforma emite el recibo digital con folio institucional. Para facturación fiscal (CFDI 4.0), el cliente deberá proporcionar su Constancia de Situación Fiscal vigente dentro del mismo mes calendario del pago. Debido a la naturaleza de servicios profesionales de ingeniería de software a medida, los pagos de hitos ya ejecutados o aprobados mediante <em>Sign-Off</em> no son reembolsables; cualquier aclaración o disputa sobre un cargo deberá notificarse primero por los canales oficiales del portal antes de iniciar un contracargo.
            </p>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-shield-alt me-2"></i>3. Propiedad Intelectual y Confidencialidad</h5>
            <p>
                Salvo acuerdo expreso en contrario plasmado en el contrato maestro de servicios:
            </p>
            <ul>
                <li><strong>Código y Activos del Cliente:</strong> La propiedad del código fuente y entregables finales desarrollados a medida se transfiere íntegramente al cliente una vez liquidados los hitos correspondientes.</li>
                <li><strong>Secreto Profesional:</strong> Ambas partes se comprometen a guardar estricta confidencialidad sobre la lógica de negocio, arquitectura técnica, credenciales y datos suministrados durante el ciclo de vida del proyecto.</li>
            </ul>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-user-lock me-2"></i>4. Uso Responsable del Portal y Credenciales</h5>
            <p>
                Las credenciales de acceso al Portal de Clientes son personales e intransferibles. Es responsabilidad del usuario resguardar su contraseña y mantener activo su mecanismo de autenticación de dos factores (2FA). Cualquier actividad registrada bajo su cuenta autenticada se considerará efectuada por el usuario o personal autorizado por su empresa.
            </p>

            <h5 class="text-info fw-bold mt-4 mb-2"><i class="fas fa-gavel me-2"></i>5. Jurisdicción y Ley Aplicable</h5>
            <p>
                Para la interpretación y cumplimiento de estos Términos, las partes se someten a la legislación aplicable en los Estados Unidos Mexicanos y a los tribunales competentes de la entidad donde opere Software Tech, renunciando a cualquier otro fuero que pudiera corresponderles por razón de sus domicilios presentes o futuros.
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
