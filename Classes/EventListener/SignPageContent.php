<?php

declare(strict_types=1);

namespace CmsProvenance\ProvenanceSigning\EventListener;

use CmsProvenance\Provenance\Service\AbsoluteUrlResolver;
use CmsProvenance\ProvenanceSigning\Domain\Repository\SignedRecordRepository;
use CmsProvenance\ProvenanceSigning\Revision\RevisionLog;
use CmsProvenance\ProvenanceSigning\Signing\PageSigner;
use CmsProvenance\ProvenanceSigning\Signing\SignedPage;
use CmsProvenance\ProvenanceSigning\WellKnown\KeysHandler;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * Signs the provenance record once the page HTML is complete and before it is
 * cached, so every delivery of the cached page carries a matching signature.
 * The signed record is also stored for the audit endpoint.
 *
 * Non-cacheable (USER_INT) output is inserted after this point. It must stay
 * outside the content roots or be marked with data-cps-ignore, otherwise the
 * delivered text no longer matches the signed hash.
 */
#[AsEventListener(identifier: 'provenance-signing/sign-page-content')]
final readonly class SignPageContent
{
    public function __construct(
        private PageSigner $pageSigner,
        private SignedRecordRepository $signedRecordRepository,
        private LoggerInterface $logger,
        private AbsoluteUrlResolver $urlResolver,
        private RevisionLog $revisionLog,
        private Context $context,
    ) {}

    public function __invoke(AfterCacheableContentIsGeneratedEvent $event): void
    {
        $request = $event->getRequest();
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return;
        }
        $keyBaseUrl = $this->urlResolver->origin($site, $request) . KeysHandler::PATH . '/';

        try {
            $signedPage = $this->pageSigner->signPage(
                $this->getContent($event),
                $keyBaseUrl,
                ExtensionManagementUtility::isLoaded('provenance_audit'),
                $this->documentUrl($site, $request)
            );
            if ($signedPage === null) {
                return;
            }
            $this->setContent($event, $signedPage->html);
            $this->storeForAudit($event, $signedPage->record);
            $this->keepRevision($event, $signedPage);
        } catch (\Throwable $exception) {
            // An unsigned page is still a valid L2 page; never break delivery over a signature.
            $this->logger->error('Provenance signing failed: ' . $exception->getMessage(), ['exception' => $exception]);
        }
    }

    /**
     * The URL of the rendered page in its language, without query arguments,
     * so that it matches the page's canonical URL.
     */
    private function documentUrl(Site $site, ServerRequestInterface $request): ?string
    {
        $pageInformation = $request->getAttribute('frontend.page.information');
        if (!$pageInformation instanceof PageInformation) {
            return null;
        }
        $language = $request->getAttribute('language');

        return $this->urlResolver->resolve(
            $site->getRouter()->generateUri(
                $pageInformation->getId(),
                ['_language' => $language instanceof SiteLanguage ? $language : 0]
            ),
            $request
        );
    }

    private function storeForAudit(AfterCacheableContentIsGeneratedEvent $event, \stdClass $signedRecord): void
    {
        $request = $event->getRequest();
        $pageInformation = $request->getAttribute('frontend.page.information');
        $language = $request->getAttribute('language');
        if ($pageInformation instanceof PageInformation) {
            $this->signedRecordRepository->save(
                $pageInformation->getId(),
                $language instanceof SiteLanguage ? $language->getLanguageId() : 0,
                $signedRecord
            );
        }
    }

    /**
     * Only what the public is served: cached renders in the live workspace,
     * without a frontend login. Previews are not cached; renders for logged-in
     * frontend users are cached per user group, so they are excluded explicitly.
     */
    private function keepRevision(AfterCacheableContentIsGeneratedEvent $event, SignedPage $signedPage): void
    {
        $request = $event->getRequest();
        $pageInformation = $request->getAttribute('frontend.page.information');
        if (!$event->isCachingEnabled()
            || !$pageInformation instanceof PageInformation
            || (int)$this->context->getPropertyFromAspect('workspace', 'id', 0) !== 0
            || (bool)$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn', false)
        ) {
            return;
        }
        $language = $request->getAttribute('language');
        $this->revisionLog->record(
            $request,
            $pageInformation->getId(),
            $language instanceof SiteLanguage ? $language->getLanguageId() : 0,
            $signedPage
        );
    }

    // TYPO3 14 passes the content on the event, TYPO3 13 on the frontend controller.
    private function getContent(AfterCacheableContentIsGeneratedEvent $event): string
    {
        return method_exists($event, 'getContent') ? $event->getContent() : (string)$event->getController()->content;
    }

    private function setContent(AfterCacheableContentIsGeneratedEvent $event, string $content): void
    {
        if (method_exists($event, 'setContent')) {
            $event->setContent($content);
            return;
        }
        $event->getController()->content = $content;
    }
}
