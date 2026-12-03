<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/** Story requirement: no roles. Access is only "public" or "logged in as customer or admin". */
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

    public function testRememberMeCookieIs30DaysSecureHttpOnlyLax(): void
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

    public function testAccountRequiresLogin(): void
    {
        $ruleList = $this->accessControlRulesFromConfig();
        $account = array_values(array_filter(
            $ruleList,
            static fn (mixed $r): bool => \is_array($r) && str_contains((string) $r['path'], '/account'),
        ));

        self::assertCount(1, $account);
        self::assertSame('IS_AUTHENTICATED', ((array) $account[0])['roles']);
        // Must come before the catch-all rule `^/api`; that one stays the last.
        $paths = array_map(static fn (mixed $r): string => (string) ((array) $r)['path'], $ruleList);
        self::assertLessThan(array_search('^/api', $paths, true), array_search('^/account(/|$)', $paths, true));
    }

    /**
     * Rules from security.yaml including all `when@<env>` sections.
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
