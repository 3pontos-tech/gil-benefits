<?php

declare(strict_types=1);

namespace TresPontosTech\IntegrationClint\Exceptions;

use RuntimeException;

/**
 * O Clint disse que o e-mail já existe, mas a busca ainda não o devolve (o índice de e-mail
 * atrasa alguns segundos). Não é erro de dado: o job tenta de novo e encontra o contato.
 */
final class ContactNotVisibleYet extends RuntimeException {}
