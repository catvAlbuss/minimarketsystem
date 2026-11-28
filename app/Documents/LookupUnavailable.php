<?php

namespace App\Documents;

use RuntimeException;

/** El servicio de consultas no está configurado o no respondió: se registra al cliente a mano. */
final class LookupUnavailable extends RuntimeException {}
