<?php

declare(strict_types=1);

namespace OTPHP\Test;

use InvalidArgumentException;
use OTPHP\Exception\InvalidParameterException;
use OTPHP\HOTP;
use const PHP_INT_MAX;
use const PHP_INT_MIN;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use function strlen;

/**
 * @internal
 */
final class HOTPTest extends TestCase
{
    #[Test]
    public function labelNotDefined(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The label is not set. Either label or issuer must be set.');
        $hotp = HOTP::generate();
        $hotp->getProvisioningUri();
    }

    #[Test]
    public function provisioningUriWithIssuerOnly(): void
    {
        $hotp = HOTP::generate();
        $hotp->setIssuer('My Issuer');

        $uri = $hotp->getProvisioningUri();

        static::assertStringContainsString('otpauth://hotp/My%20Issuer?', $uri);
        static::assertStringContainsString('issuer=My%20Issuer', $uri);
    }

    #[Test]
    public function provisioningUriWithLabelOnly(): void
    {
        $hotp = HOTP::generate();
        $hotp->setLabel('alice@foo.bar');

        $uri = $hotp->getProvisioningUri();

        static::assertStringContainsString('otpauth://hotp/alice%40foo.bar?', $uri);
        static::assertStringNotContainsString('issuer=', $uri);
    }

    #[Test]
    public function provisioningUriWithIssuerAndLabel(): void
    {
        $hotp = HOTP::generate();
        $hotp->setIssuer('My Project');
        $hotp->setLabel('alice@foo.bar');

        $uri = $hotp->getProvisioningUri();

        static::assertStringContainsString('otpauth://hotp/My%20Project%3Aalice%40foo.bar?', $uri);
        static::assertStringContainsString('issuer=My%20Project', $uri);
    }

    #[Test]
    public function issuerHasColon(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Issuer must not contain a colon.');
        $otp->setIssuer('foo%3Abar');
    }

    #[Test]
    public function issuerHasColon2(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Issuer must not contain a colon.');
        $otp->setIssuer('foo%3abar');
    }

    #[Test]
    public function labelSimpleAccountName(): void
    {
        // Valid: simple account name per spec example
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp->setLabel('alice@gmail.com');

        static::assertSame('alice@gmail.com', $otp->getLabel());
    }

    #[Test]
    public function labelWithLiteralColonAndSpace(): void
    {
        // Valid per spec: Provider1:Alice%20Smith
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp->setLabel('Provider1:Alice%20Smith');

        static::assertSame('Provider1:Alice%20Smith', $otp->getLabel());
    }

    #[Test]
    public function labelWithEncodedColonAndSpaces(): void
    {
        // Valid per spec: Big%20Corporation%3A%20alice%40bigco.com
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp->setLabel('Big%20Corporation%3A%20alice%40bigco.com');

        static::assertSame('Big%20Corporation%3A%20alice%40bigco.com', $otp->getLabel());
    }

    #[Test]
    public function labelIssue225Format(): void
    {
        // Issue #225: Provider%3Ausername%40domain.com
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp->setLabel('Provider%3Ausername%40domain.com');

        static::assertSame('Provider%3Ausername%40domain.com', $otp->getLabel());
    }

    #[Test]
    public function labelWithLiteralColonSeparator(): void
    {
        // Valid: issuer:account format
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp->setLabel('Provider:username@domain.com');

        static::assertSame('Provider:username@domain.com', $otp->getLabel());
    }

    #[Test]
    public function labelWithMultipleColonsInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may contain a colon.');
        $otp->setLabel('foo:bar:baz');
    }

    #[Test]
    public function labelWithColonInAccountPartInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may contain a colon.');
        $otp->setLabel('Provider:user:name@domain.com');
    }

    #[Test]
    public function labelWithEncodedColonAtStartOfAccountPartInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may contain a colon.');
        $otp->setLabel('Provider:%3Aname@domain.com');
    }

    #[Test]
    public function labelWithLowerCaseEncodedColonAfterEncodedSeparatorInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may contain a colon.');
        $otp->setLabel('Provider%3A%3aname@domain.com');
    }

    #[Test]
    public function labelWithEncodedColonAfterLeadingSpacesInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may contain a colon.');
        $otp->setLabel('Provider:%20%3Aname@domain.com');
    }

    #[Test]
    public function labelWithLeadingSpacesAndDigitsInAccountPart(): void
    {
        // Valid: the optional leading %20 and the digits are part of the account name, not a colon
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp->setLabel('Provider:%20%202020name@domain.com');

        static::assertSame('Provider:%20%202020name@domain.com', $otp->getLabel());
    }

    #[Test]
    public function provisioningUriWithAnIssuerAndAccountLabelAndNoIssuer(): void
    {
        // A label in issuer:account form is accepted by setLabel(), so the provisioning URI must render it
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp->setLabel('Provider:alice');

        static::assertSame(
            'otpauth://hotp/Provider%3Aalice?counter=0&secret=JDDK4U6G3BJLEZ7Y',
            $otp->getProvisioningUri()
        );
    }

    #[Test]
    public function provisioningUriWithAnIssuerAndAccountLabelAndAnIssuerInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp->setLabel('Provider:alice');
        $otp->setIssuer('Other');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Label must not contain a colon when an issuer is set.');
        $otp->getProvisioningUri();
    }

    #[Test]
    public function labelWithEmptyIssuerPartInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may be empty.');
        $otp->setLabel(':alice');
    }

    #[Test]
    public function labelWithEmptyAccountPartInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may be empty.');
        $otp->setLabel('Provider:');
    }

    #[Test]
    public function labelWithAnAccountPartMadeOfSpacesOnlyInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may be empty.');
        $otp->setLabel('Provider%3A%20%20');
    }

    #[Test]
    public function labelMadeOfASeparatorOnlyInvalid(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Neither issuer nor account name in label may be empty.');
        $otp->setLabel(':');
    }

    #[Test]
    public function withLabelMethod(): void
    {
        // Test withLabel() method (readonly pattern)
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $newOtp = $otp->withLabel('Provider%3Ausername@domain.com');

        static::assertSame('Provider%3Ausername@domain.com', $newOtp->getLabel());
        static::assertNull($otp->getLabel()); // Original unchanged
    }

    #[Test]
    public function digitsIsNot1OrMore(): void
    {
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Digits must be between 1 and 10.');
        $htop->setDigits(0);
    }

    #[Test]
    public function digitsCannotExceedTheMaximum(): void
    {
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Digits must be between 1 and 10.');
        $htop->setDigits(11);
    }

    #[Test]
    public function tenDigitCodesAreTheTruncatedValuesOfRfc4226(): void
    {
        // RFC 4226, Appendix D: with 10 digits, the code is the whole 31-bit truncated value, which is below 10^10.
        // On 32-bit PHP, 10 ** 10 is a float, which the modulo turned into 1410065408 (10^10 mod 2^32): the codes of
        // counters 3, 4 and 6 came out wrong, with a deprecation notice on every call.
        $otp = HOTP::createFromSecret('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')->withDigits(10);
        $expected = [
            '1284755224',
            '1094287082',
            '0137359152',
            '1726969429',
            '1640338314',
            '0868254676',
            '1918287922',
            '0082162583',
            '0673399871',
            '0645520489',
        ];

        foreach ($expected as $counter => $code) {
            static::assertSame($code, $otp->at($counter));
        }
    }

    #[Test]
    public function counterIsNot1OrMore(): void
    {
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Counter must be at least 0.');
        $htop->setCounter(-500);
    }

    #[Test]
    public function counterOutOfTheIntegerRangeIsRejected(): void
    {
        // An (int) cast saturated it to PHP_INT_MAX
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "counter" parameter must be an integer.');
        $htop->setParameter('counter', '99999999999999999999');
    }

    #[Test]
    public function counterGivenAsAZeroPaddedStringIsAccepted(): void
    {
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $htop->setParameter('counter', '0042');

        static::assertSame(42, $htop->getCounter());
    }

    #[Test]
    public function aNegativeZeroPaddedCounterKeepsItsSign(): void
    {
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidParameterException::class);
        $this->expectExceptionMessage('Counter must be at least 0.');
        $htop->setParameter('counter', '-0042');
    }

    #[Test]
    public function digestIsNotSupported(): void
    {
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The "foo" digest is not supported.');
        $htop->setDigest('foo');
    }

    #[Test]
    public function digestTooShortIsRejected(): void
    {
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'The "md5" digest produces a 16-byte hash which is too short for the RFC 4226 dynamic truncation; at least 19 bytes are required.'
        );
        $htop->withDigest('md5');
    }

    #[Test]
    #[DataProvider('specCompliantDigests')]
    public function specCompliantDigestsAreAccepted(string $digest): void
    {
        $htop = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y')->withDigest($digest);

        static::assertSame($digest, $htop->getDigest());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function specCompliantDigests(): iterable
    {
        yield ['sha1'];
        yield ['sha256'];
        yield ['sha512'];
    }

    /**
     * xpectedExceptionMessage.
     */
    #[Test]
    public function secretShouldBeBase32Encoded(): void
    {
        $otp = HOTP::createFromSecret(random_bytes(32));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to decode the secret. Is it correctly base32 encoded?');
        $otp->at(0);
    }

    #[Test]
    public function secretMadeOfPaddingOnlyIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Secret must not be empty.');

        HOTP::createFromSecret('==');
    }

    #[Test]
    public function objectCreationValid(): void
    {
        $otp = HOTP::generate();

        static::assertMatchesRegularExpression('/^[A-Z2-7]+$/', $otp->getSecret());
    }

    #[Test]
    public function getProvisioningUri(): void
    {
        $readonlyOtp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y')
            ->withCounter(1000)
            ->withDigest('sha1')
            ->withDigits(8)
            ->withLabel('alice@foo.bar')
            ->withIssuer('My Project')
            ->withParameter('image', 'https://foo.bar/baz')
        ;

        $expectedUri = 'otpauth://hotp/My%20Project%3Aalice%40foo.bar?counter=1000&digits=8&image=https%3A%2F%2Ffoo.bar%2Fbaz&issuer=My%20Project&secret=JDDK4U6G3BJLEZ7Y';
        static::assertSame($expectedUri, $readonlyOtp->getProvisioningUri());

        $mutableOtp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $mutableOtp->setCounter(1000);
        $mutableOtp->setDigest('sha1');
        $mutableOtp->setDigits(8);
        $mutableOtp->setLabel('alice@foo.bar');
        $mutableOtp->setIssuer('My Project');
        $mutableOtp->setParameter('image', 'https://foo.bar/baz');

        static::assertSame($expectedUri, $mutableOtp->getProvisioningUri());
    }

    #[Test]
    public function verifyCounterInvalid(): void
    {
        $otp = $this->createHOTP(8, 'sha1', 1000);

        static::assertFalse($otp->verify('98449994', 100));
    }

    #[Test]
    public function verifyCounterChanged(): void
    {
        $otp = $this->createHOTP(8, 'sha1', 1100);

        static::assertTrue($otp->verify('98449994'));
        static::assertFalse($otp->verify('11111111', 1099));
        static::assertSame(1101, $otp->getCounter());
    }

    #[Test]
    public function verifyValidInWindow(): void
    {
        $otp = $this->createHOTP(8, 'sha1', 1000);

        static::assertTrue($otp->verify('59647237', 1000, 50));
        static::assertFalse($otp->verify('59647237', 1000, 50));
        static::assertFalse($otp->verify('59647237', 2000, 50));
    }

    #[Test]
    public function verifyStopsAtTheLastAcceptedCounter(): void
    {
        // Regression test for GHSA-526c-px8p-72x8: near PHP_INT_MAX, the window
        // loop overflowed the counter to a float and raised a TypeError instead
        // of returning a boolean. The last counter that can be accepted is now
        // PHP_INT_MAX - 1, and an exhausted counter accepts nothing.
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y')->withCounter(PHP_INT_MAX - 2);

        static::assertFalse($otp->verify('ABCDEF', null, 10));
        static::assertSame(PHP_INT_MAX - 2, $otp->getCounter());
        static::assertTrue($otp->verify($otp->at(PHP_INT_MAX - 1), null, 10));
        static::assertSame(PHP_INT_MAX, $otp->getCounter());
        static::assertFalse($otp->verify($otp->at(PHP_INT_MAX), null, 10));
        static::assertFalse($otp->verify($otp->at(PHP_INT_MAX)));
        static::assertSame(PHP_INT_MAX, $otp->getCounter());
    }

    #[Test]
    public function windowCannotBePhpIntMin(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The window must be greater than PHP_INT_MIN.');
        $otp->verify('123456', null, PHP_INT_MIN);
    }

    #[Test]
    public function inputCannotBeNegative(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The input must be at least 0.');
        $otp->at(-1);
    }

    #[Test]
    public function generateWithDefaultSecretSize(): void
    {
        $otp = HOTP::generate();

        static::assertMatchesRegularExpression('/^[A-Z2-7]+$/', $otp->getSecret());
        // Default secret size is 64 bytes, which encodes to ceil(64 * 8 / 5) = 103 base32 chars
        static::assertSame(103, strlen($otp->getSecret()));
    }

    #[Test]
    public function generateWithCustomSecretSize(): void
    {
        $otp = HOTP::generate(16);

        static::assertMatchesRegularExpression('/^[A-Z2-7]+$/', $otp->getSecret());
        // 16 bytes encodes to ceil(16 * 8 / 5) = 26 base32 chars
        static::assertSame(26, strlen($otp->getSecret()));
    }

    #[Test]
    public function generateWithCustomSecretSizeViaCreate(): void
    {
        $otp = HOTP::create(secretSize: 32);

        static::assertMatchesRegularExpression('/^[A-Z2-7]+$/', $otp->getSecret());
        // 32 bytes encodes to ceil(32 * 8 / 5) = 52 base32 chars
        static::assertSame(52, strlen($otp->getSecret()));
    }

    #[Test]
    public function generateWithInvalidSecretSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Secret size must be at least 1.');
        HOTP::generate(0);
    }

    #[Test]
    public function generateWithNegativeSecretSize(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Secret size must be at least 1.');
        HOTP::generate(-5);
    }

    #[Test]
    public function withSecretMethodReturnsNewInstance(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $newOtp = $otp->withSecret('NEWSECRETBASE32A');

        static::assertSame('NEWSECRETBASE32A', $newOtp->getSecret());
        static::assertSame('JDDK4U6G3BJLEZ7Y', $otp->getSecret()); // Original unchanged
        static::assertNotSame($otp, $newOtp);
    }

    #[Test]
    public function withDigitsMethodReturnsNewInstance(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $newOtp = $otp->withDigits(8);

        static::assertSame(8, $newOtp->getDigits());
        static::assertSame(6, $otp->getDigits()); // Original unchanged
        static::assertNotSame($otp, $newOtp);
    }

    #[Test]
    public function withDigestMethodReturnsNewInstance(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $newOtp = $otp->withDigest('sha256');

        static::assertSame('sha256', $newOtp->getDigest());
        static::assertSame('sha1', $otp->getDigest()); // Original unchanged
        static::assertNotSame($otp, $newOtp);
    }

    #[Test]
    public function withIssuerMethodReturnsNewInstance(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $newOtp = $otp->withIssuer('My Service');

        static::assertSame('My Service', $newOtp->getIssuer());
        static::assertNull($otp->getIssuer()); // Original unchanged
        static::assertNotSame($otp, $newOtp);
    }

    #[Test]
    public function withIssuerIncludedAsParameterMethodReturnsNewInstance(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $otp = $otp->withIssuer('My Service'); // Need issuer first
        $newOtp = $otp->withIssuerIncludedAsParameter(false);

        static::assertFalse($newOtp->isIssuerIncludedAsParameter());
        static::assertTrue($otp->isIssuerIncludedAsParameter()); // Original unchanged
        static::assertNotSame($otp, $newOtp);
    }

    #[Test]
    public function withParameterMethodReturnsNewInstance(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $newOtp = $otp->withParameter('foo', 'bar');

        static::assertSame('bar', $newOtp->getParameter('foo'));
        static::assertFalse($otp->hasParameter('foo')); // Original unchanged
        static::assertNotSame($otp, $newOtp);
    }

    #[Test]
    public function withCounterMethodReturnsNewInstance(): void
    {
        $otp = HOTP::createFromSecret('JDDK4U6G3BJLEZ7Y');
        $newOtp = $otp->withCounter(1000);

        static::assertSame(1000, $newOtp->getCounter());
        static::assertSame(0, $otp->getCounter()); // Original unchanged
        static::assertNotSame($otp, $newOtp);
    }

    /**
     * @param non-empty-string $digest
     * @param non-empty-string $secret
     * @param non-empty-string $label
     * @param non-empty-string $issuer
     */
    private function createHOTP(
        int $digits,
        string $digest,
        int $counter,
        string $secret = 'JDDK4U6G3BJLEZ7Y',
        string $label = 'alice@foo.bar',
        string $issuer = 'My Project'
    ): HOTP {
        return HOTP::createFromSecret($secret)
            ->withCounter($counter)
            ->withDigest($digest)
            ->withDigits($digits)
            ->withLabel($label)
            ->withIssuer($issuer);
    }
}
