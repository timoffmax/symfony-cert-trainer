<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\OwnerCredentials;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class SecurityControllerTest extends WebTestCase
{
    private const string LOGIN_BUTTON = 'Log in';

    private const string LOGOUT_BUTTON = 'Log out';

    private const string THROTTLING_POOL = 'cache.login_throttling';

    private const int MAX_ATTEMPTS = 5;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $pool = static::getContainer()->get(self::THROTTLING_POOL);
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
    }

    public function testAnonymousRequestRedirectsToLogin(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testLoginPageShowsTheForm(): void
    {
        $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form.login-form input[name="_csrf_token"]');
        self::assertSelectorNotExists('form.logout-form');
    }

    public function testBadPasswordShowsErrorAndKeepsLoginRequired(): void
    {
        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::WRONG_PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Invalid credentials.');
        self::assertInputValueSame('_username', OwnerCredentials::USERNAME);

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testUnknownUserIsRefusedLikeBadPassword(): void
    {
        $this->logIn('someone-else', OwnerCredentials::PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Invalid credentials.');
    }

    public function testGoodLoginOpensDashboard(): void
    {
        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Dashboard');
        self::assertSelectorTextContains('.signed-in-as', OwnerCredentials::USERNAME);
    }

    public function testLoginPageRedirectsSignedInOwnerToDashboard(): void
    {
        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);

        $this->client->request('GET', '/login');

        self::assertResponseRedirects('/');
    }

    public function testLoginWithoutCsrfTokenIsRefused(): void
    {
        $this->client->request('POST', '/login', [
            '_username' => OwnerCredentials::USERNAME,
            '_password' => OwnerCredentials::PASSWORD,
        ]);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Invalid CSRF token.');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testLogoutByGetIsNotAllowed(): void
    {
        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);

        $this->client->request('GET', '/logout');

        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertStillSignedIn();
    }

    public function testLogoutByGetWithValidTokenIsNotAllowed(): void
    {
        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);
        $crawler = $this->client->request('GET', '/');
        $token = $crawler->filter('form.logout-form input[name="_csrf_token"]')->attr('value');

        $this->client->request('GET', '/logout', ['_csrf_token' => $token]);

        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertStillSignedIn();
    }

    public function testLogoutPostWithoutCsrfTokenIsRefused(): void
    {
        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);

        $this->client->request('POST', '/logout');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertStillSignedIn();
    }

    public function testLogoutPostWithWrongCsrfTokenIsRefused(): void
    {
        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);

        $this->client->request('POST', '/logout', ['_csrf_token' => 'not-the-token']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertStillSignedIn();
    }

    public function testLogoutPostWithCsrfTokenEndsSession(): void
    {
        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);
        $this->client->request('GET', '/');

        $this->client->submitForm(self::LOGOUT_BUTTON);

        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testSixthAttemptIsThrottledEvenWithGoodPassword(): void
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::WRONG_PASSWORD);
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert-error', 'Invalid credentials.');
        }

        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Too many failed login attempts, please try again in 15 minutes.');
        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    public function testGoodLoginResetsFailedAttempts(): void
    {
        for ($attempt = 1; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::WRONG_PASSWORD);
        }

        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::PASSWORD);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        $this->client->submitForm(self::LOGOUT_BUTTON);

        $this->logIn(OwnerCredentials::USERNAME, OwnerCredentials::WRONG_PASSWORD);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-error', 'Invalid credentials.');
    }

    private function logIn(string $username, string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm(self::LOGIN_BUTTON, [
            '_username' => $username,
            '_password' => $password,
        ]);
    }

    private function assertStillSignedIn(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form.logout-form');
    }
}
