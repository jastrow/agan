<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Story-Vorgabe: keine Rollen. Zugriff ist nur „öffentlich“ oder „als Customer oder Admin angemeldet“.
 */
final class SecurityConfigurationTest extends KernelTestCase
{
    private const array ALLOWED_ACCESS_ATTRIBUTES = ['PUBLIC_ACCESS', 'IS_AUTHENTICATED', 'IS_AUTHENTICATED_FULLY'];

    public function testRoleHierarchyIsEmpty(): void
    {
        self::bootKernel();

        self::assertSame([], self::getContainer()->getParameter('security.role_hierarchy.roles'));
    }

    public function testAccessControlUsesNoRoles(): void
    {
        $accessControlRules = $this->accessControlRulesFromConfig();
        self::assertNotEmpty($accessControlRules);

        foreach ($accessControlRules as $rule) {
            self::assertIsArray($rule);
            $attributes = (array) ($rule['roles'] ?? []);
            self::assertNotEmpty($attributes, 'access_control-Regel ohne roles: ' . json_encode($rule));

            foreach ($attributes as $attribute) {
                self::assertIsString($attribute);
                self::assertStringStartsNotWith('ROLE_', $attribute);
                self::assertContains($attribute, self::ALLOWED_ACCESS_ATTRIBUTES);
            }
        }
    }

    public function testAuthenticatedCatchAllRuleProtectsApi(): void
    {
        $accessControlRules = $this->accessControlRulesFromConfig();
        $lastRule = end($accessControlRules);

        self::assertSame(['path' => '^/api', 'roles' => 'IS_AUTHENTICATED_FULLY'], $lastRule);
    }

    public function testRememberMeCookieIst30TageSecureHttponlyLax(): void
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3) . '/config/packages/security.yaml');
        self::assertIsArray($config);
        $security = $config['security'];
        self::assertIsArray($security);
        $firewalls = $security['firewalls'];
        self::assertIsArray($firewalls);
        $main = $firewalls['main'];
        self::assertIsArray($main);

        self::assertSame(
            ['lifetime' => 2592000, 'secure' => true, 'httponly' => true, 'samesite' => 'lax'],
            array_intersect_key(
                (array) $main['remember_me'],
                array_flip(['lifetime', 'secure', 'httponly', 'samesite']),
            ),
        );
    }

    public function testKontoVerlangtAnmeldung(): void
    {
        $regeln = $this->accessControlRulesFromConfig();
        $konto = array_values(array_filter(
            $regeln,
            static fn (mixed $r): bool => \is_array($r) && str_contains((string) $r['path'], '/konto'),
        ));

        self::assertCount(1, $konto);
        self::assertSame('IS_AUTHENTICATED', ((array) $konto[0])['roles']);
        // Muss vor der catch-all-Regel `^/api` stehen; diese bleibt die letzte.
        $pfade = array_map(static fn (mixed $r): string => (string) ((array) $r)['path'], $regeln);
        self::assertLessThan(array_search('^/api', $pfade, true), array_search('^/konto(/|$)', $pfade, true));
    }

    /**
     * Regeln aus security.yaml inklusive aller `when@<env>`-Abschnitte.
     *
     * @return list<mixed>
     */
    private function accessControlRulesFromConfig(): array
    {
        $config = Yaml::parseFile(\dirname(__DIR__, 3) . '/config/packages/security.yaml');
        self::assertIsArray($config);

        $rules = [];
        foreach ($config as $key => $section) {
            $securitySection = match (true) {
                $key === 'security' => $section,
                str_starts_with((string) $key, 'when@') && \is_array($section) => $section['security'] ?? [],
                default => [],
            };
            self::assertIsArray($securitySection);
            self::assertArrayNotHasKey('role_hierarchy', $securitySection);

            foreach ((array) ($securitySection['access_control'] ?? []) as $rule) {
                $rules[] = $rule;
            }
        }

        return $rules;
    }
}
