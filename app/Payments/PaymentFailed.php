<?php

namespace App\Payments;

use RuntimeException;

/** Cargo rechazado o pasarela sin respuesta. El mensaje es para el cliente (sin detalles técnicos). */
final class PaymentFailed extends RuntimeException {}
