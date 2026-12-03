<?php
declare(strict_types=1);

namespace App\Controller\Api\Internal\V1;

use App\Auth\Actor;
use App\Error\ApiException;
use App\Error\ErrorCode;
use App\Middleware\RequestSignatureMiddleware;

/**
 * The platform super admin behind a signed internal call (Phase 03 §8a / Addendum A): the
 * Onboarding user id from X-Platform-Actor, which RequestSignatureMiddleware has verified as part
 * of the signature. Required: 401 without it.
 */
trait PlatformActorTrait
{
    /**
     * @return \App\Auth\Actor
     */
    protected function platformActor(): Actor
    {
        $ref = $this->request->getHeaderLine(RequestSignatureMiddleware::ACTOR_HEADER);
        if (!preg_match('/^[A-Za-z0-9_.@:-]{1,64}$/', $ref)) {
            throw new ApiException(
                ErrorCode::UNAUTHENTICATED,
                'A valid, signed X-Platform-Actor header is required.',
                401,
            );
        }
        $ip = $this->request->clientIp();

        return Actor::platform($ref, $ip === '' ? null : $ip);
    }
}
