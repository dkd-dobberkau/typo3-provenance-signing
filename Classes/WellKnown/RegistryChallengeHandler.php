<?php

declare(strict_types=1);

namespace CmsProvenance\ProvenanceSigning\WellKnown;

use CmsProvenance\Provenance\WellKnown\WellKnownHandlerInterface;
use CmsProvenance\ProvenanceSigning\Registry\ChallengeResponseStore;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Serves the signed answer to a registry challenge at
 * /.well-known/content-provenance/registry-challenge, written by the command
 * provenance:registry:challenge. A registry fetches it to check that the
 * requester controls the domain and holds the site key.
 */
final readonly class RegistryChallengeHandler implements WellKnownHandlerInterface
{
    public const SUB_PATH = 'registry-challenge';

    public function __construct(
        private ChallengeResponseStore $store,
    ) {}

    public function getSubPath(): string
    {
        return self::SUB_PATH;
    }

    public function handle(ServerRequestInterface $request, string $remainder): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $json = $remainder === '' && $site instanceof Site ? $this->store->read($site->getIdentifier()) : null;
        if ($json === null) {
            return new JsonResponse(['error' => 'no open registry challenge'], 404);
        }

        $response = new Response('php://temp', 200, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
        $response->getBody()->write($json);

        return $response;
    }
}
