<?php

declare(strict_types=1);

namespace CmsProvenance\ProvenanceSigning\Command;

use CmsProvenance\ProvenanceSigning\Key\KeyStore;
use CmsProvenance\ProvenanceSigning\Registry\ChallengeResponseStore;
use CmsProvenance\ProvenanceSigning\Signing\RecordSigner;
use CmsProvenance\ProvenanceSigning\WellKnown\RegistryChallengeHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Answers a registry challenge: signs {registry, site, nonce} with the active
 * site key and publishes it at /.well-known/content-provenance/registry-challenge
 * for one hour, so the registry can attest that the site holds its key.
 */
#[AsCommand(name: 'provenance:registry:challenge', description: 'Publish the signed answer to a registry challenge for one hour.')]
final class RegistryChallengeCommand extends Command
{
    public function __construct(
        private readonly KeyStore $keyStore,
        private readonly RecordSigner $recordSigner,
        private readonly ChallengeResponseStore $store,
        private readonly SiteFinder $siteFinder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('registry', InputArgument::OPTIONAL, 'DID of the registry, e.g. did:web:cms-provenance.org:registry')
            ->addArgument('nonce', InputArgument::OPTIONAL, 'Nonce the registry issued')
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Site identifier; needed when there is more than one site')
            ->addOption('url', null, InputOption::VALUE_REQUIRED, 'Origin of the site, if its base has no host, e.g. https://example.org')
            ->addOption('remove', null, InputOption::VALUE_NONE, 'Withdraw a published answer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $site = $this->site((string)$input->getOption('site'));
        if ($site === null) {
            $io->error('Name the site with --site; available: ' . implode(', ', array_keys($this->siteFinder->getAllSites())));
            return Command::FAILURE;
        }
        if ($input->getOption('remove')) {
            $io->success($this->store->remove($site->getIdentifier()) ? 'Answer withdrawn.' : 'There was no answer to withdraw.');
            return Command::SUCCESS;
        }

        $registry = trim((string)$input->getArgument('registry'));
        $nonce = trim((string)$input->getArgument('nonce'));
        if (!str_starts_with($registry, 'did:') || $nonce === '') {
            $io->error('Pass the registry DID and the nonce it issued.');
            return Command::FAILURE;
        }
        $origin = $this->origin($site, (string)$input->getOption('url'));
        if ($origin === null) {
            $io->error('The site base has no scheme and host; pass --url, e.g. --url=https://example.org');
            return Command::FAILURE;
        }
        $key = $this->keyStore->activeKey();
        if ($key === null) {
            $io->error('No active site key; run provenance:keys:generate first.');
            return Command::FAILURE;
        }

        $response = $this->recordSigner->sign((object)[
            '@type' => 'RegistryChallengeResponse',
            'registry' => $registry,
            'site' => $origin,
            'nonce' => $nonce,
            'issuedAt' => gmdate('Y-m-d\TH:i:s\Z'),
        ], $key->keyId, $this->keyStore->secretKey($key->keyId));
        $this->store->write($site->getIdentifier(), $response);

        $io->success(sprintf(
            'Published for one hour at %s/.well-known/content-provenance/%s, signed with %s. Tell the registry to attest now.',
            $origin,
            RegistryChallengeHandler::SUB_PATH,
            $key->keyId
        ));
        return Command::SUCCESS;
    }

    private function site(string $identifier): ?Site
    {
        if ($identifier !== '') {
            try {
                return $this->siteFinder->getSiteByIdentifier($identifier);
            } catch (SiteNotFoundException) {
                return null;
            }
        }
        $sites = $this->siteFinder->getAllSites();

        return count($sites) === 1 ? reset($sites) : null;
    }

    /** Scheme, host and port, from --url or the site base. */
    private function origin(Site $site, string $url): ?string
    {
        $parts = parse_url($url !== '' ? $url : (string)$site->getBase());
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return strtolower($parts['scheme']) . '://' . strtolower($parts['host']) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
