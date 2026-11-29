<?php

declare(strict_types=1);

namespace CmsProvenance\ProvenanceSigning\Tests\Functional;

use CmsProvenance\ProvenanceSigning\Canonicalization\JsonCanonicalizer;
use CmsProvenance\ProvenanceSigning\Command\RegistryChallengeCommand;
use CmsProvenance\ProvenanceSigning\Key\KeyStore;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class RegistryChallengeTest extends FunctionalTestCase
{
    private const REGISTRY = 'did:web:cms-provenance.org:registry';
    private const URL = 'http://localhost/.well-known/content-provenance/registry-challenge';

    protected array $testExtensionsToLoad = ['cms-provenance/provenance', 'cms-provenance/provenance-signing'];

    private string $keyDirectory;

    protected function setUp(): void
    {
        $this->keyDirectory = sys_get_temp_dir() . '/provenance-signing-registry-test';
        array_map('unlink', glob($this->keyDirectory . '/*') ?: []);
        $this->configurationToUseInTestInstance = [
            'EXTENSIONS' => ['provenance_signing' => ['keyDirectory' => $this->keyDirectory]],
        ];
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/SignedPage.csv');
        $this->setUpFrontendRootPage(1, ['EXT:provenance_signing/Tests/Functional/Fixtures/page.typoscript']);
        $this->get(SiteWriter::class)->createNewBasicSite('main', 1, 'http://localhost/');
    }

    protected function tearDown(): void
    {
        $this->command(['--remove' => true]);
        array_map('unlink', glob($this->keyDirectory . '/*') ?: []);
        @rmdir($this->keyDirectory);
        parent::tearDown();
    }

    #[Test]
    public function signedAnswerIsServedAndVerifiesWithTheSiteKey(): void
    {
        $key = (new KeyStore($this->keyDirectory))->generate();

        self::assertSame(Command::SUCCESS, $this->command(['registry' => self::REGISTRY, 'nonce' => 'n-1'])->getStatusCode());
        $response = $this->executeFrontendSubRequest(new InternalRequest(self::URL));
        $answer = json_decode((string)$response->getBody(), false, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('RegistryChallengeResponse', $answer->{'@type'});
        self::assertSame(self::REGISTRY, $answer->registry);
        self::assertSame('http://localhost', $answer->site);
        self::assertSame('n-1', $answer->nonce);
        self::assertSame($key->keyId, $answer->signature->keyId);
        self::assertTrue(sodium_crypto_sign_verify_detached(
            sodium_base642bin($answer->signature->signatureValue, SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
            (new JsonCanonicalizer())->canonicalizeRecord($answer),
            $key->publicKey
        ));
    }

    #[Test]
    public function withdrawnOrMissingAnswerIsNotFound(): void
    {
        (new KeyStore($this->keyDirectory))->generate();
        self::assertSame(404, $this->executeFrontendSubRequest(new InternalRequest(self::URL))->getStatusCode());

        $this->command(['registry' => self::REGISTRY, 'nonce' => 'n-1']);
        $this->command(['--remove' => true]);

        self::assertSame(404, $this->executeFrontendSubRequest(new InternalRequest(self::URL))->getStatusCode());
    }

    #[Test]
    public function answerNeedsAnActiveKeyAndARegistryDid(): void
    {
        self::assertSame(Command::FAILURE, $this->command(['registry' => self::REGISTRY, 'nonce' => 'n-1'])->getStatusCode());
        (new KeyStore($this->keyDirectory))->generate();
        self::assertSame(Command::FAILURE, $this->command(['registry' => 'https://not-a-did', 'nonce' => 'n-1'])->getStatusCode());
    }

    private function command(array $input): CommandTester
    {
        $tester = new CommandTester($this->get(RegistryChallengeCommand::class));
        $tester->execute($input);

        return $tester;
    }
}
