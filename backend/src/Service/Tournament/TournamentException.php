<?php

namespace App\Service\Tournament;

/**
 * Business rule violation in the tournaments module; mapped to HTTP 422 (see api_platform.exception_to_status).
 */
final class TournamentException extends \DomainException
{
}
