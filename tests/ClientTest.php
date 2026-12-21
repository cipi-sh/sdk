<?php

declare(strict_types=1);

namespace Cipi\Sdk\Tests;

use Cipi\Sdk\Cipi;
use Cipi\Sdk\Exception\AuthenticationException;
use Cipi\Sdk\Exception\AuthorizationException;
use Cipi\Sdk\Exception\ConfigurationException;
use Cipi\Sdk\Exception\ConflictException;
use Cipi\Sdk\Exception\NotFoundException;
use Cipi\Sdk\Exception\RateLimitException;
use Cipi\Sdk\Exception\ServerException;
use Cipi\Sdk\Exception\ValidationException;
use Cipi\Sdk\Tests\Support\FakeTransport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    public function test_it_sends_a_bearer_token_over_https_and_keeps_it_out_of_the_url(): void
    {
        $transport = new FakeTransport;
        $cipi = $this->client($transport);

        $cipi->server()->status();

        $call = $transport->calls[0];
        $this->assertSame('GET', $call['method']);
        $this->assertSame('https://panel.test/api/status', $call['url']);
        $this->assertContains('Authorization: Bearer secret-token', $call['headers']);
        $this->assertStringNotContainsString('secret-token', $call['url']);
        $this->assertFalse($call['allow_http']);
    }

    public function test_it_sends_the_actor_for_the_audit_trail_only_when_set(): void
    {
        $transport = new FakeTransport;
        Cipi::connect('https://panel.example.com', 'secret-token', ['transport' => $transport, 'actor' => 'andrea@example.com'])->apps()->list();
        Cipi::connect('https://panel.example.com', 'secret-token', ['transport' => $transport])->apps()->list();

        $this->assertContains('X-Cipi-Actor: andrea@example.com', $transport->calls[0]['headers']);
        $this->assertSame([], array_values(array_filter($transport->calls[1]['headers'], static fn (string $h): bool => str_starts_with($h, 'X-Cipi-Actor'))));
    }

    public function test_it_sends_where_the_actor_is_only_when_set(): void
    {
        $transport = new FakeTransport;
        Cipi::connect('https://panel.example.com', 'secret-token', ['transport' => $transport, 'actor' => 'andrea@example.com', 'actor_ip' => '203.0.113.9'])->apps()->list();
        Cipi::connect('https://panel.example.com', 'secret-token', ['transport' => $transport, 'actor' => 'andrea@example.com'])->apps()->list();

        $this->assertContains('X-Cipi-Actor-Ip: 203.0.113.9', $transport->calls[0]['headers']);
        $this->assertSame([], array_values(array_filter($transport->calls[1]['headers'], static fn (string $h): bool => str_starts_with($h, 'X-Cipi-Actor-Ip'))));
    }

    public function test_it_rejects_an_actor_ip_that_is_not_one_address(): void
    {
        $this->expectException(ConfigurationException::class);
        Cipi::connect('https://panel.example.com', 'secret-token', ['transport' => new FakeTransport, 'actor_ip' => "203.0.113.9\r\nX-Evil: 1"]);
    }

    public function test_it_rejects_an_actor_that_could_break_the_header(): void
    {
        $this->expectException(ConfigurationException::class);
        Cipi::connect('https://panel.example.com', 'secret-token', ['transport' => new FakeTransport, 'actor' => "andrea\r\nX-Evil: 1"]);
    }

    public function test_aws_data_refuses_before_sending(): void
    {
        $t = new FakeTransport;
        $c = Cipi::connect('https://panel.example.com', 'secret-token', ['transport' => $t]);
        foreach ([
            fn () => $c->aws()->enableDatabase('shop', class: 'cache.t4g.micro'),
            fn () => $c->aws()->enableDatabase('shop', storage: 10),
            fn () => $c->aws()->enableDatabase('shop', copy: false, replace: true),
            fn () => $c->aws()->enableCache('shop', class: 'db.t4g.micro'),
            fn () => $c->aws()->enableQueues('shop', []),
            fn () => $c->aws()->enableQueues('shop', ['Bad']),
            fn () => $c->aws()->enableQueues('shop', array_map(static fn (int $i): string => 'q'.$i, range(1, 11))),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("call {$i} was sent");
            } catch (\Cipi\Sdk\Exception\ConfigurationException) {
                $this->assertSame([], $t->calls, "call {$i}: nothing sent");
            }
        }
    }

    public function test_aws_has_nothing_that_deletes(): void
    {
        $methods = array_map(static fn (\ReflectionMethod $m): string => strtolower($m->name), (new \ReflectionClass(\Cipi\Sdk\Resources\Aws::class))->getMethods(\ReflectionMethod::IS_PUBLIC));
        foreach (['destroy', 'delete', 'remove', 'uninstall'] as $verb) {
            foreach ($methods as $name) {
                $this->assertStringNotContainsString($verb, $name, "aws()->{$name}: deleting an identity, a bucket or AWS is the server's shell only");
            }
        }
    }

    public function test_cipi_6_has_nothing_that_is_the_servers_shell(): void
    {
        $publicOf = static fn (string $class): array => array_map(
            static fn (\ReflectionMethod $m): string => strtolower($m->name),
            array_filter((new \ReflectionClass($class))->getMethods(\ReflectionMethod::IS_PUBLIC), static fn (\ReflectionMethod $m): bool => ! $m->isConstructor()),
        );

        // A disk's key does not travel through a panel: encryption is read, and nothing else.
        $this->assertSame(['status'], array_values($publicOf(\Cipi\Sdk\Resources\Encryption::class)));
        // Where the logs go is set at the server's shell.
        $this->assertSame(['status', 'test'], array_values($publicOf(\Cipi\Sdk\Resources\LogForwarding::class)));
        // The SSH port moves in two steps: there is no one-step move.
        $this->assertSame(['get', 'move', 'confirm', 'revert'], array_values($publicOf(\Cipi\Sdk\Resources\SshPort::class)));

        foreach ([\Cipi\Sdk\Resources\Waf::class, \Cipi\Sdk\Resources\Mailer::class, \Cipi\Sdk\Resources\Storage::class, \Cipi\Sdk\Resources\PointInTime::class] as $class) {
            foreach ($publicOf($class) as $name) {
                foreach (['uninstall', 'purge', 'export', 'import', 'secret'] as $verb) {
                    $this->assertStringNotContainsString($verb, $name, "{$class}::{$name}: removing a service, a bucket to or from a file and a key's secret are the server's shell only");
                }
            }
        }
        // A Docker project from outside is a repository or the text of its compose file: never a file or a folder of the server.
        $params = [];
        foreach ((new \ReflectionClass(\Cipi\Sdk\Resources\Docker::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            foreach ($m->getParameters() as $p) {
                $params[] = $p->name;
            }
        }
        $this->assertNotContains('file', $params);
        $this->assertNotContains('folder', $params);
        $this->assertSame(['name', 'preset', 'tag', 'memory', 'cpus', 'app', 'env'], array_map(static fn (\ReflectionParameter $p): string => $p->name, (new \ReflectionMethod(\Cipi\Sdk\Resources\Docker::class, 'add'))->getParameters()));
    }

    public function test_cipi_6_sends_only_what_was_given(): void
    {
        $transport = new FakeTransport;
        $cipi = $this->client($transport);

        $cipi->storage()->link('media', 'shop');
        $cipi->mailer()->check();
        $cipi->securityScanner()->scan('shop');
        $cipi->docker()->remove('mail');
        $cipi->analytics()->get('shop', '30d');
        $cipi->pitr()->recover('shop_db', ago: '15m');
        $cipi->storage()->quota('media', 'none');

        $this->assertSame(['PUT', 'https://panel.test/api/storage/buckets/media/apps/shop', null], [$transport->calls[0]['method'], $transport->calls[0]['url'], $transport->calls[0]['body']]);
        $this->assertSame('https://panel.test/api/mailer/check', $transport->calls[1]['url']);
        // The scan that submits forms is asked for in so many words, or not at all.
        $this->assertNull($transport->calls[2]['body']);
        $this->assertNull($transport->calls[3]['body']);
        $this->assertSame('https://panel.test/api/apps/shop/analytics?range=30d', $transport->calls[4]['url']);
        $this->assertSame('{"ago":"15m"}', $transport->calls[5]['body']);
        $this->assertSame('{"quota":"none"}', $transport->calls[6]['body']);
    }

    public function test_a_name_in_a_path_cannot_leave_it(): void
    {
        $transport = new FakeTransport;
        $cipi = $this->client($transport);

        $cipi->mailer()->removeUser('news@shop.example.com');
        $cipi->balancers()->drain('shoplb', '10.0.0.11:80');
        $cipi->optimizer()->translations('shop', 'pt-br');

        $this->assertSame('https://panel.test/api/mailer/users/news%40shop.example.com', $transport->calls[0]['url']);
        $this->assertSame('https://panel.test/api/balancers/shoplb/backends/10.0.0.11%3A80/drain', $transport->calls[1]['url']);
        $this->assertSame('https://panel.test/api/apps/shop/optimizer/tm/pt-br', $transport->calls[2]['url']);

        foreach ([fn () => $cipi->storage()->bucket('media/../keys'), fn () => $cipi->storage()->key(''), fn () => $cipi->docker()->logs("mail\nx")] as $call) {
            try {
                $call();
                $this->fail('a name that would leave its place in the path was sent');
            } catch (\Cipi\Sdk\Exception\ConfigurationException) {
                $this->assertCount(3, $transport->calls);
            }
        }
    }

    public function test_serverless_has_no_artisan_and_no_uninstall(): void
    {
        $methods = array_map(static fn (\ReflectionMethod $m): string => strtolower($m->name), (new \ReflectionClass(\Cipi\Sdk\Resources\Serverless::class))->getMethods(\ReflectionMethod::IS_PUBLIC));
        foreach (['run', 'artisan', 'uninstall'] as $verb) {
            foreach ($methods as $name) {
                $this->assertStringNotContainsString($verb, $name, "serverless()->{$name}: artisan on Lambda and removing Lambda are the server's shell only");
            }
        }
    }

    public function test_serverless_refuses_what_the_panel_would_refuse_before_sending_it(): void
    {
        $transport = new FakeTransport;
        $sls = $this->client($transport)->serverless();
        foreach ([
            fn () => $sls->enable('shop', ['mode' => 'lambda']),
            fn () => $sls->setup('none'),
            fn () => $sls->logs('shop', 'yesterday'),
            fn () => $sls->logs('shop', '1h', 'queue'),
        ] as $call) {
            try {
                $call();
                $this->fail('Sent what the panel would refuse');
            } catch (ConfigurationException) {
            }
        }
        $this->assertSame([], $transport->calls);
    }

    public function test_bans_refuse_what_the_panel_would_refuse_before_sending_it(): void
    {
        $transport = new FakeTransport;
        $bans = $this->client($transport)->bans();
        foreach ([
            fn () => $bans->check('1.2.3.4;id'),
            fn () => $bans->check('203.0.113.0/24'),
            fn () => $bans->check('example.com'),
            fn () => $bans->lift('--help'),
            fn () => $bans->lift('203.0.113.7', 'rec;id'),
            fn () => $bans->lift('203.0.113.7', ''),
            fn () => $bans->lift('203.0.113.0/24', 'recidive'),
        ] as $call) {
            try {
                $call();
                $this->fail('Sent what the panel would refuse');
            } catch (ConfigurationException) {
            }
        }
        $this->assertSame([], $transport->calls);
    }

    public function test_bans_list_reads_the_firewall(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 200, 'headers' => [], 'body' => (string) json_encode(['data' => ['fail2ban' => ['running' => true, 'jails' => [['jail' => 'recidive', 'banned' => ['203.0.113.7'], 'repeat_offenders' => true, 'bans' => [['ip' => '203.0.113.7', 'left' => 600000]]]]], 'crowdsec' => ['decisions' => [['ip' => '198.51.100.4', 'reason' => 'x']]]]])];
        $list = $this->client($transport)->bans()->list();
        $this->assertSame('recidive', $list['fail2ban']['jails'][0]['jail']);
        $this->assertTrue($list['fail2ban']['jails'][0]['repeat_offenders']);
        $this->assertSame('198.51.100.4', $list['crowdsec_decisions'][0]['ip']);
        $this->assertSame('GET', $transport->calls[0]['method']);
        $this->assertStringEndsWith('/api/firewall', $transport->calls[0]['url']);
    }

    public function test_sbom_refuses_a_format_the_panel_does_not_know(): void
    {
        $this->expectException(ConfigurationException::class);
        Cipi::connect('https://panel.example.com', 'secret-token', ['transport' => new FakeTransport])->sbom()->get('shop', 'xml');
    }

    public function test_it_accepts_a_base_url_that_already_includes_api(): void
    {
        $transport = new FakeTransport;
        $cipi = Cipi::connect('https://panel.test/api/', 'secret-token', [
            'transport' => $transport,
            'sleeper' => static function (): void {},
        ]);

        $cipi->apps()->list();

        $this->assertSame('https://panel.test/api/apps', $transport->calls[0]['url']);
    }

    public function test_it_refuses_plaintext_http_unless_explicitly_allowed(): void
    {
        $this->expectException(ConfigurationException::class);
        Cipi::connect('http://panel.test', 'secret-token');
    }

    public function test_it_allows_http_for_a_local_panel_when_requested(): void
    {
        $transport = new FakeTransport;
        $cipi = Cipi::connect('http://127.0.0.1:8080', 'secret-token', [
            'allow_http' => true,
            'transport' => $transport,
            'sleeper' => static function (): void {},
        ]);

        $cipi->server()->status();

        $this->assertSame('http://127.0.0.1:8080/api/status', $transport->calls[0]['url']);
        $this->assertTrue($transport->calls[0]['allow_http']);
    }

    public function test_it_rejects_a_token_that_could_break_the_authorization_header(): void
    {
        $this->expectException(ConfigurationException::class);
        Cipi::connect('https://panel.test', "secret\r\nX-Injected: yes");
    }

    public function test_it_rejects_credentials_and_query_strings_in_the_base_url(): void
    {
        $this->expectException(ConfigurationException::class);
        Cipi::connect('https://user:secret-token@panel.test/api?token=secret-token', 'secret-token');
    }

    public function test_it_redacts_the_token_from_errors_and_debug_output(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = [
            'status' => 500,
            'body' => '{"error":"failed for secret-token"}',
            'headers' => [],
        ];
        $cipi = $this->client($transport);

        try {
            $cipi->server()->status();
            $this->fail('Expected a server exception.');
        } catch (ServerException $exception) {
            $this->assertStringNotContainsString('secret-token', $exception->getMessage());
            $this->assertStringContainsString('[redacted]', $exception->getMessage());
        }

        $debug = print_r($cipi, true);
        $this->assertStringNotContainsString('secret-token', $debug);
    }

    public function test_it_maps_http_errors(): void
    {
        $this->assertError(401, AuthenticationException::class);
        $this->assertError(403, AuthorizationException::class);
        $this->assertError(404, NotFoundException::class);
        $this->assertError(409, ConflictException::class);
        $this->assertError(422, ValidationException::class);
        $this->assertError(500, ServerException::class);
    }

    public function test_yml_status_is_refused_without_the_ability_or_on_an_older_cipi(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = [
            'status' => 403,
            'body' => '{"message":"Invalid ability provided."}',
            'headers' => [],
        ];

        try {
            $this->client($transport)->yml()->status('shop');
            $this->fail('Expected an authorization exception.');
        } catch (AuthorizationException $exception) {
            $this->assertSame(403, $exception->getCode());
        }
        $this->assertCount(1, $transport->calls);

        // Cipi < 5.6.4 has no `cipi yml plan --json`: the panel answers 503.
        $transport = new FakeTransport;
        $transport->queue = array_fill(0, 3, [
            'status' => 503,
            'body' => '{"error":"cipi yml plan failed"}',
            'headers' => [],
        ]);

        try {
            $this->client($transport)->yml()->status('shop');
            $this->fail('Expected a server exception.');
        } catch (ServerException $exception) {
            $this->assertSame(503, $exception->getCode());
            $this->assertStringContainsString('cipi yml plan failed', $exception->getMessage());
        }
    }

    public function test_yml_status_returns_the_plan_as_sent(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = [
            'status' => 200,
            'body' => '{"data":{"app":"shop","file":"/home/shop/current/cipi-staging.yml","env":"staging","auto":true,"valid":true,"in_sync":false,"errors":[],"warnings":[],"changes":[{"kind":"php","summary":"PHP 8.3 → 8.4"}],"blockers":["PHP 8.5 is not installed — run: cipi php install 8.5"],"notes":[]}}',
            'headers' => [],
        ];

        $data = $this->client($transport)->yml()->status('shop')['data'];

        // A staging app reads cipi-staging.yml first; env says which label the file was chosen for.
        $this->assertSame('staging', $data['env']);
        $this->assertSame('/home/shop/current/cipi-staging.yml', $data['file']);
        $this->assertFalse($data['in_sync']);
        $this->assertSame([['kind' => 'php', 'summary' => 'PHP 8.3 → 8.4']], $data['changes']);
        $this->assertSame(['PHP 8.5 is not installed — run: cipi php install 8.5'], $data['blockers']);

        $transport->queue[] = [
            'status' => 200,
            'body' => '{"data":{"app":"shop","file":null,"auto":false,"valid":null,"in_sync":null,"errors":[],"warnings":[],"changes":[],"blockers":[],"notes":[]}}',
            'headers' => [],
        ];

        $data = $this->client($transport)->yml()->status('shop')['data'];

        $this->assertNull($data['file']);
        $this->assertNull($data['valid']);
        $this->assertNull($data['in_sync']);
        // cipi/api < 1.36.0 sends no env: the app is production and the file is cipi.yml.
        $this->assertArrayNotHasKey('env', $data);
        $this->assertSame('production', $data['env'] ?? 'production');
    }

    public function test_apps_carry_their_environment_label_and_older_panels_omit_it(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = [
            'status' => 200,
            'body' => '{"data":[{"app":"shop","domain":"staging.shop.test","php":"8.4","branch":"develop","repository":"git@github.com:acme/shop.git","env":"staging"}]}',
            'headers' => [],
        ];
        $transport->queue[] = [
            'status' => 200,
            'body' => '{"data":{"app":"shop","domain":"staging.shop.test","php":"8.4","branch":"develop","repository":"git@github.com:acme/shop.git","env":"staging","suspended":false}}',
            'headers' => [],
        ];
        $cipi = $this->client($transport);

        $this->assertSame('staging', $cipi->apps()->list()['data'][0]['env']);
        $this->assertSame('staging', $cipi->apps()->get('shop')['data']['env']);

        // cipi/api < 1.36.0 has no environment labels: the key is absent and the app is production.
        $transport->queue[] = [
            'status' => 200,
            'body' => '{"data":{"app":"shop","domain":"shop.test","php":"8.4","branch":"main","repository":""}}',
            'headers' => [],
        ];

        $app = $cipi->apps()->get('shop')['data'];

        $this->assertArrayNotHasKey('env', $app);
        $this->assertSame('production', $app['env'] ?? 'production');
    }

    public function test_zero_trust_reads_the_mesh_network_next_to_the_tunnel(): void
    {
        $transport = new FakeTransport;
        $cipi = $this->client($transport);

        // A server on a tailnet with no Cloudflare tunnel: `enabled` is Cloudflare's alone.
        $body = '{"data":{"enabled":false,"tunnel":null,"mesh":"tailscale","mesh_state":"connected","mesh_ip":"100.101.102.103","raw":"",'
            .'"details":{"enabled":false,"mesh":{"enabled":true,"provider":"tailscale","connected":true,"ip":"100.101.102.103",'
            .'"key_expiry":null,"peers":{"total":3,"online":2},"lock":{"ssh":true,"http":false},"warnings":[]}}}}';
        $transport->queue[] = ['status' => 200, 'body' => $body, 'headers' => []];
        $transport->queue[] = ['status' => 200, 'body' => $body, 'headers' => []];

        $status = $cipi->zeroTrust()->status()['data'];
        $this->assertFalse($status['enabled']);
        $this->assertSame('tailscale', $status['mesh']);
        $this->assertSame('100.101.102.103', $status['mesh_ip']);

        $mesh = $cipi->zeroTrust()->mesh();
        $this->assertSame('tailscale', $mesh['provider']);
        $this->assertSame(['ssh' => true, 'http' => false], $mesh['lock']);
        $this->assertSame(2, $mesh['peers']['online']);
        $this->assertSame('GET', $transport->calls[1]['method']);
        $this->assertStringEndsWith('/zt', $transport->calls[1]['url']);

        // No mesh on, a server that says nothing of one, and an older panel with no details at all.
        foreach ([
            '{"data":{"enabled":true,"mesh":null,"details":{"enabled":true,"mesh":{"enabled":false,"provider":null,"active":null}}}}',
            '{"data":{"enabled":true,"details":{"enabled":true,"tunnel":{"name":"t"}}}}',
            '{"data":{"enabled":true,"raw":"Cloudflare Zero Trust","details":null}}',
        ] as $older) {
            $transport->queue[] = ['status' => 200, 'body' => $older, 'headers' => []];
            $this->assertNull($cipi->zeroTrust()->mesh());
        }
    }

    public function test_protocols_reads_http2_and_http3_and_an_older_server_says_nothing(): void
    {
        $transport = new FakeTransport;
        $cipi = $this->client($transport);

        $transport->queue[] = ['status' => 200, 'headers' => [], 'body' => '{"data":{"ufw":{"active":true},"real_ip":null,"protocols":{'
            .'"nginx":{"version":"1.31.9","security":"patched","floor":"1.31.9","autoupdate":true},'
            .'"http2":{"enabled":true,"available":true,"reason":null,"elsewhere":[]},'
            .'"http3":{"enabled":true,"available":true,"reason":null,"elsewhere":[],"https_vhosts":3,"vhosts":2,"without":["old"],"udp":"closed","held_by":["cloudflare"]}}}}'];

        $p = $cipi->protocols()->status();
        $this->assertTrue($p['http2']['enabled']);
        $this->assertSame(2, $p['http3']['vhosts']);
        $this->assertSame('closed', $p['http3']['udp']);
        $this->assertSame(['cloudflare'], $p['http3']['held_by']);
        $this->assertSame('patched', $p['nginx']['security']);

        // A server that does not report them, and one whose firewall answer has no data at all.
        foreach (['{"data":{"ufw":{"active":true},"real_ip":null}}', '{"data":{"protocols":null}}', '{"data":[]}'] as $older) {
            $transport->queue[] = ['status' => 200, 'body' => $older, 'headers' => []];
            $this->assertNull($cipi->protocols()->status());
        }
    }

    public function test_a_protocol_the_server_refuses_is_a_validation_error_with_its_reason(): void
    {
        $transport = new FakeTransport;
        $reason = 'nginx 1.31.8 is below 1.31.9, the release with the latest HTTP/3 fixes: with HTTP/3 on, what it lacks can be reached';
        $transport->queue[] = ['status' => 422, 'body' => json_encode(['error' => $reason]), 'headers' => []];

        try {
            $this->client($transport)->protocols()->enableHttp3();
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('is below 1.31.9', $exception->getMessage());
        }
        // A change is never sent twice.
        $this->assertCount(1, $transport->calls);
    }

    public function test_a_lock_the_server_refuses_is_a_validation_error_with_its_reason(): void
    {
        $transport = new FakeTransport;
        $reason = 'Nobody has signed in over SSH through Tailscale yet. Do it once from a device of the network (ssh cipi@100.101.102.103).';
        $transport->queue[] = ['status' => 422, 'body' => json_encode(['error' => $reason]), 'headers' => []];

        try {
            $this->client($transport)->zeroTrust()->lockMesh('ssh');
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Nobody has signed in over SSH through Tailscale yet', $exception->getMessage());
        }
        // A change is never sent twice.
        $this->assertCount(1, $transport->calls);
    }

    public function test_a_join_answers_with_zero_trust_after_it_and_never_repeats_the_key(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 200, 'body' => '{"data":{"enabled":false,"mesh":"netbird","mesh_state":"connected","mesh_ip":"100.76.3.41","details":{"mesh":{"enabled":true,"provider":"netbird"}}},"message":"NetBird: web1 is on the network as 100.76.3.41"}', 'headers' => []];

        $answer = $this->client($transport)->zeroTrust()->joinMesh(\Cipi\Sdk\Resources\ZeroTrust::NETBIRD, 'A1B2C3D4-E5F6-7890');

        $this->assertSame('netbird', $answer['data']['mesh']);
        $this->assertSame('NetBird: web1 is on the network as 100.76.3.41', $answer['message']);
        $this->assertStringNotContainsString('A1B2C3D4-E5F6-7890', json_encode($answer));
        $this->assertSame('{"provider":"netbird","key":"A1B2C3D4-E5F6-7890"}', $transport->calls[0]['body']);
    }

    public function test_a_transfer_is_ready_only_when_the_target_takes_the_key_and_the_passphrase(): void
    {
        $answer = fn (string $data) => ['status' => 200, 'body' => '{"data":'.$data.'}', 'headers' => []];
        $transport = new FakeTransport;
        $transport->queue = [
            $answer('{"ok":true,"host":"203.0.113.9","port":22,"user":"cipi","cipi":"5.18.0","auto_passphrase":true,"reason":null,"message":null}'),
            // It answers, but its Cipi cannot take the passphrase from the source.
            $answer('{"ok":true,"host":"203.0.113.9","port":22,"user":"cipi","cipi":"5.17.2","auto_passphrase":false,"reason":null,"message":null}'),
            $answer('{"ok":false,"host":"203.0.113.9","port":22,"user":"cipi","cipi":null,"auto_passphrase":false,"reason":"not-trusted","message":"Permission denied"}'),
            $answer('{}'),
        ];
        $sync = $this->client($transport)->sync();

        $this->assertTrue($sync->ready('203.0.113.9'));
        $this->assertFalse($sync->ready('203.0.113.9'));
        $this->assertFalse($sync->ready('203.0.113.9'));
        $this->assertFalse($sync->ready('203.0.113.9', 2222));
        $this->assertSame('{"host":"203.0.113.9","port":2222}', $transport->calls[3]['body']);
        $this->assertCount(4, $transport->calls);
    }

    public function test_a_push_is_a_job_and_sends_no_passphrase(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 202, 'body' => '{"job_id":"7c0e3a52-1111-4222-8333-444455556666","status":"pending"}', 'headers' => []];

        $job = $this->client($transport)->sync()->push('203.0.113.9', ['shop'], true);

        $this->assertSame('7c0e3a52-1111-4222-8333-444455556666', $job['job_id']);
        $sent = json_decode($transport->calls[0]['body'], true);
        $this->assertSame(['host', 'port', 'apps', 'with_db', 'with_storage'], array_keys($sent));
        $this->assertStringNotContainsString('pass', strtolower($transport->calls[0]['body']));
    }

    public function test_a_key_that_is_not_one_is_a_validation_error(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 422, 'body' => '{"message":"That is not one SSH public key (type, key, comment — on one line)","error":"That is not one SSH public key (type, key, comment — on one line)"}', 'headers' => []];

        try {
            $this->client($transport)->sync()->trust('hello');
            $this->fail('trust() took a word for a key');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('not one SSH public key', $e->getMessage());
        }
    }

    public function test_a_forge_that_refuses_the_new_deploy_key_says_so_and_manual_goes_on(): void
    {
        $refusal = "GitHub did not take the new key: GitHub deploy key failed (HTTP 404): 'acme/shop' is not visible to the saved token";
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 422, 'body' => json_encode(['error' => $refusal, 'forge_refused' => true, 'hint' => 'manual']), 'headers' => []];
        $transport->queue[] = ['status' => 200, 'body' => '{"data":{"app":"shop","public_key":"ssh-ed25519 AAAA shop@cipi","fingerprint":"SHA256:new","provider":"github","token":true,"registered":false,"where":["GitHub: repository → Settings → Deploy keys → Add deploy key"],"regenerated":true,"manual":true,"forge_error":null,"previous_fingerprint":"SHA256:old","previous_removed":false,"repository_access":null,"repository_error":null}}', 'headers' => []];
        $cipi = $this->client($transport);

        try {
            $cipi->apps()->regenerateDeployKey('shop');
            $this->fail('Expected the forge refusal.');
        } catch (ValidationException $exception) {
            $this->assertTrue($exception->forgeRefused());
            $this->assertSame('manual', $exception->hint());
            $this->assertSame($refusal, $exception->getMessage());
            $this->assertSame([], $exception->errors());
        }

        $key = $cipi->apps()->regenerateDeployKey('shop', manual: true)['data'];

        $this->assertSame('{"manual":false}', $transport->calls[0]['body']);
        $this->assertSame('{"manual":true}', $transport->calls[1]['body']);
        $this->assertTrue($key['manual']);
        $this->assertFalse($key['registered']);
        $this->assertSame('SHA256:old', $key['previous_fingerprint']);
        $this->assertNotSame([], $key['where']);
    }

    public function test_a_refusal_that_is_not_the_forges_is_not_taken_for_one(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 422, 'body' => '{"error":"A deploy of \'shop\' is running","forge_refused":false,"hint":"manual"}', 'headers' => []];
        $transport->queue[] = ['status' => 422, 'body' => '{"message":"The verbose field must not be greater than 3.","errors":{"verbose":["The verbose field must not be greater than 3."]}}', 'headers' => []];
        $cipi = $this->client($transport);

        try {
            $cipi->apps()->regenerateDeployKey('shop');
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertFalse($exception->forgeRefused());
        }

        try {
            $cipi->deploys()->start('shop', verbose: 4);
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertFalse($exception->forgeRefused());
            $this->assertNull($exception->hint());
            $this->assertSame(['verbose' => ['The verbose field must not be greater than 3.']], $exception->errors());
        }
        // The SDK does not pre-validate the verbosity: the panel owns the rule.
        $this->assertSame('{"verbose":4}', $transport->calls[1]['body']);
    }

    public function test_a_server_with_no_database_server_says_so_and_the_plan_is_read(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 200, 'body' => '{"data":{"default":null,"local":false,"engines":[{"engine":"mariadb","status":"not_installed","port":3306,"default":false,"server":"mariadb","label":"MariaDB"}]}}', 'headers' => []];
        $transport->queue[] = ['status' => 200, 'body' => '{"data":{"engine":"mariadb","server":"mariadb","label":"MariaDB","default":true,"answers":true,"databases":["shop"],"registry":["shop"],"apps":[{"app":"shop","database":"local"},{"app":"ext","database":"rds"}],"apps_local":["shop"],"apps_elsewhere":["ext"],"switch":{"to":"mysql","label":"MySQL","possible":false},"remove":{"needs_force":true,"default_after":null,"engines_after":[]}}}', 'headers' => []];
        $cipi = $this->client($transport);

        $engines = $cipi->databases()->engines()['data'];
        $plan = $cipi->databases()->uninstallPlan('mariadb')['data'];

        $this->assertFalse($engines['local']);
        $this->assertSame('https://panel.test/api/dbs/engines/mariadb/uninstall', $transport->calls[1]['url']);
        $this->assertSame('GET', $transport->calls[1]['method']);
        $this->assertSame(['shop'], $plan['apps_local']);
        $this->assertTrue($plan['remove']['needs_force']);
        $this->assertFalse($plan['switch']['possible']);
        $this->assertNull($plan['remove']['default_after']);
    }

    public function test_a_bad_environment_label_is_a_validation_error(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = [
            'status' => 422,
            'body' => '{"message":"The env field format is invalid.","errors":{"env":["The env field format is invalid."]}}',
            'headers' => [],
        ];

        try {
            $this->client($transport)->apps()->update('shop', ['env' => 'Staging!']);
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertSame(['env' => ['The env field format is invalid.']], $exception->errors());
        }
        // The SDK does not pre-validate the label: the panel owns the rule.
        $this->assertSame('{"env":"Staging!"}', $transport->calls[0]['body']);
        $this->assertCount(1, $transport->calls);
    }

    public function test_validation_errors_stay_on_the_exception(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = [
            'status' => 422,
            'body' => '{"message":"The name field is required.","errors":{"name":["The name field is required."]}}',
            'headers' => [],
        ];

        try {
            $this->client($transport)->databases()->create('bad name');
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertSame(['name' => ['The name field is required.']], $exception->errors());
        }
    }

    public function test_safe_reads_retry_a_short_rate_limit_and_writes_do_not(): void
    {
        $transport = new FakeTransport;
        $slept = [];
        $transport->queue = [
            ['status' => 429, 'body' => '{"error":"slow down"}', 'headers' => ['retry-after' => '0']],
            ['status' => 200, 'body' => '{"data":[]}', 'headers' => []],
        ];
        $cipi = $this->client($transport, static function (float $seconds) use (&$slept): void {
            $slept[] = $seconds;
        });

        $this->assertSame(['data' => []], $cipi->apps()->list());
        $this->assertCount(2, $transport->calls);
        $this->assertSame([0.0], $slept);

        $transport->calls = [];
        $transport->queue = [
            ['status' => 429, 'body' => '{"error":"slow down"}', 'headers' => ['retry-after' => '1']],
        ];

        try {
            $cipi->apps()->delete('shop');
            $this->fail('Expected a rate limit exception.');
        } catch (RateLimitException $exception) {
            $this->assertSame(1, $exception->retryAfter);
        }
        $this->assertCount(1, $transport->calls);
    }

    public function test_an_env_order_lists_each_key_once(): void
    {
        $transport = new FakeTransport;
        $cipi = $this->client($transport);

        foreach ([[], ['APP_NAME', 'APP_NAME'], ['a' => 'APP_NAME']] as $order) {
            try {
                $cipi->env()->reorder('shop', $order);
                $this->fail('refused: '.json_encode($order));
            } catch (ConfigurationException) {
                // nothing sent
            }
        }
        $this->assertSame([], $transport->calls);
    }

    public function test_it_refuses_to_send_the_token_to_an_absolute_path(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->client(new FakeTransport)->request('GET', 'https://evil.test/steal');
    }

    public function test_a_package_id_is_one_path_segment(): void
    {
        $transport = new FakeTransport;

        try {
            $this->client($transport)->packages()->install('../apps/shop');
            $this->fail('Expected a ConfigurationException');
        } catch (ConfigurationException) {
            $this->assertSame([], $transport->calls);
        }
    }

    public function test_a_certificate_of_your_own_is_read_from_the_files_a_ca_gives(): void
    {
        $dir = sys_get_temp_dir().'/cipi-sdk-cert-'.bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        $cert = "-----BEGIN CERTIFICATE-----\nleaf\n-----END CERTIFICATE-----\n";
        $key = "-----BEGIN PRIVATE KEY-----\nkey\n-----END PRIVATE KEY-----\n";
        $chain = "-----BEGIN CERTIFICATE-----\nintermediate\n-----END CERTIFICATE-----\n";
        file_put_contents($dir.'/cert.pem', $cert);
        file_put_contents($dir.'/key.pem', $key);
        file_put_contents($dir.'/chain.pem', $chain);
        $transport = new FakeTransport;

        try {
            $this->client($transport)->ssl()->installCustomFromFiles('shop', $dir.'/cert.pem', $dir.'/key.pem', $dir.'/chain.pem');
        } finally {
            array_map('unlink', glob($dir.'/*') ?: []);
            rmdir($dir);
        }

        $this->assertCount(1, $transport->calls);
        $this->assertSame('PUT', $transport->calls[0]['method']);
        $this->assertSame('https://panel.test/api/apps/shop/ssl/custom', $transport->calls[0]['url']);
        $this->assertSame(
            ['certificate' => $cert, 'private_key' => $key, 'chain' => $chain],
            json_decode((string) $transport->calls[0]['body'], true),
        );
    }

    public function test_a_ca_that_is_not_pem_or_half_an_account_binding_is_not_sent(): void
    {
        $transport = new FakeTransport;
        $ssl = $this->client($transport)->ssl();

        foreach ([
            fn () => $ssl->trust('/usr/local/share/ca-certificates/root.crt'),
            fn () => $ssl->trustFromFile('/nonexistent/root-ca.pem'),
            fn () => $ssl->setAcme('https://ca.internal/directory', 'kid-1'),
            fn () => $ssl->setAcme('https://ca.internal/directory', null, 'hmac-key'),
        ] as $call) {
            try {
                $call();
                $this->fail('Sent what the panel would refuse');
            } catch (ConfigurationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([], $transport->calls);
    }

    public function test_a_ca_is_trusted_from_its_file(): void
    {
        $transport = new FakeTransport;
        $dir = sys_get_temp_dir().'/cipi-sdk-ca-'.getmypid();
        @mkdir($dir);
        file_put_contents($dir.'/root.pem', "-----BEGIN CERTIFICATE-----\nROOT\n-----END CERTIFICATE-----\n");
        try {
            $this->client($transport)->ssl()->trustFromFile($dir.'/root.pem');
        } finally {
            @unlink($dir.'/root.pem');
            @rmdir($dir);
        }
        $this->assertSame('POST', $transport->calls[0]['method']);
        $this->assertSame('https://panel.test/api/ssl/trust', $transport->calls[0]['url']);
        $this->assertSame('{"certificate":"-----BEGIN CERTIFICATE-----\nROOT\n-----END CERTIFICATE-----\n"}', $transport->calls[0]['body']);
    }

    public function test_a_path_or_a_missing_file_is_not_sent_as_a_certificate(): void
    {
        $transport = new FakeTransport;
        $ssl = $this->client($transport)->ssl();
        $key = "-----BEGIN PRIVATE KEY-----\nkey\n-----END PRIVATE KEY-----\n";

        foreach ([
            fn () => $ssl->installCustom('shop', '/etc/ssl/shop/fullchain.pem', $key),
            fn () => $ssl->installCustom('shop', "-----BEGIN CERTIFICATE-----\nleaf\n-----END CERTIFICATE-----\n", '/etc/ssl/shop/privkey.pem'),
            fn () => $ssl->installCustomFromFiles('shop', '/nonexistent/cert.pem', '/nonexistent/key.pem'),
        ] as $call) {
            try {
                $call();
                $this->fail('What is not a certificate and its key left for the panel');
            } catch (ConfigurationException $e) {
                $this->assertStringNotContainsString('-----BEGIN PRIVATE KEY-----', $e->getMessage());
            }
        }

        $this->assertSame([], $transport->calls);
    }

    #[DataProvider('endpoints')]
    public function test_resources_call_the_panel_routes(callable $call, string $method, string $url, ?string $body): void
    {
        $transport = new FakeTransport;
        $cipi = $this->client($transport);

        $call($cipi);

        $this->assertSame($method, $transport->calls[0]['method']);
        $this->assertSame($url, $transport->calls[0]['url']);
        $this->assertSame($body, $transport->calls[0]['body']);
    }

    /**
     * @return array<string, array{0: callable, 1: string, 2: string, 3: ?string}>
     */
    public static function endpoints(): array
    {
        $base = 'https://panel.test/api';

        return [
            'apps list' => [fn (Cipi $c) => $c->apps()->list(), 'GET', $base.'/apps', null],
            'apps create' => [fn (Cipi $c) => $c->apps()->create(['user' => 'shop', 'domain' => 'shop.test']), 'POST', $base.'/apps', '{"user":"shop","domain":"shop.test"}'],
            'apps create node_build' => [fn (Cipi $c) => $c->apps()->create(['user' => 'shop', 'domain' => 'shop.test', 'repository' => 'git@github.com:acme/shop.git', 'node_build' => 'npm ci && npm run build']), 'POST', $base.'/apps', '{"user":"shop","domain":"shop.test","repository":"git@github.com:acme/shop.git","node_build":"npm ci && npm run build"}'],
            'apps create env' => [fn (Cipi $c) => $c->apps()->create(['user' => 'shop', 'domain' => 'staging.shop.test', 'branch' => 'develop', 'env' => 'staging']), 'POST', $base.'/apps', '{"user":"shop","domain":"staging.shop.test","branch":"develop","env":"staging"}'],
            'apps create wordpress' => [fn (Cipi $c) => $c->apps()->create(['user' => 'blog', 'domain' => 'blog.test', 'repository' => 'git@github.com:acme/blog.git', 'framework' => 'wordpress', 'docroot' => 'web']), 'POST', $base.'/apps', '{"user":"blog","domain":"blog.test","repository":"git@github.com:acme/blog.git","framework":"wordpress","docroot":"web"}'],
            'apps create symfony' => [fn (Cipi $c) => $c->apps()->create(['user' => 'api', 'domain' => 'api.test', 'repository' => 'git@github.com:acme/api.git', 'framework' => 'symfony', 'db' => 'api', 'engine' => 'pgsql']), 'POST', $base.'/apps', '{"user":"api","domain":"api.test","repository":"git@github.com:acme/api.git","framework":"symfony","db":"api","engine":"pgsql"}'],
            'apps create laravel-rust' => [fn (Cipi $c) => $c->apps()->create(['user' => 'fast', 'domain' => 'fast.test', 'repository' => 'git@github.com:acme/fast.git', 'framework' => 'laravel-rust', 'no_db' => true, 'queue' => false, 'scheduler' => false]), 'POST', $base.'/apps', '{"user":"fast","domain":"fast.test","repository":"git@github.com:acme/fast.git","framework":"laravel-rust","no_db":true,"queue":false,"scheduler":false}'],
            'apps update laravel-rust worker' => [fn (Cipi $c) => $c->apps()->update('fast', ['queue' => true, 'scheduler' => false]), 'PUT', $base.'/apps/fast', '{"queue":true,"scheduler":false}'],
            'apps update' => [fn (Cipi $c) => $c->apps()->update('shop', ['php' => '8.4']), 'PUT', $base.'/apps/shop', '{"php":"8.4"}'],
            'apps update env' => [fn (Cipi $c) => $c->apps()->update('shop', ['env' => 'preview-42']), 'PUT', $base.'/apps/shop', '{"env":"preview-42"}'],
            'apps webhook' => [fn (Cipi $c) => $c->apps()->recreateWebhook('shop', true), 'POST', $base.'/apps/shop/webhook/recreate', '{"rotate_secret":true}'],
            'apps create public' => [fn (Cipi $c) => $c->apps()->create(['user' => 'docs', 'domain' => 'docs.test', 'repository' => 'https://github.com/laravel/docs.git', 'public' => true]), 'POST', $base.'/apps', '{"user":"docs","domain":"docs.test","repository":"https://github.com/laravel/docs.git","public":true}'],
            'apps update public' => [fn (Cipi $c) => $c->apps()->update('docs', ['public' => false]), 'PUT', $base.'/apps/docs', '{"public":false}'],
            'server domain show' => [fn (Cipi $c) => $c->serverDomain()->show(), 'GET', $base.'/server/domain', null],
            'server domain set' => [fn (Cipi $c) => $c->serverDomain()->set('*.example.com'), 'PUT', $base.'/server/domain', '{"domain":"*.example.com"}'],
            'server domain set flags' => [fn (Cipi $c) => $c->serverDomain()->set('cipi.example.com', ssl: false, skipDnsCheck: true), 'PUT', $base.'/server/domain', '{"domain":"cipi.example.com","ssl":false,"skip_dns_check":true}'],
            'server domain remove' => [fn (Cipi $c) => $c->serverDomain()->remove(), 'DELETE', $base.'/server/domain', null],
            'server domain sync' => [fn (Cipi $c) => $c->serverDomain()->sync(), 'POST', $base.'/server/domain/sync', null],
            'webhook show' => [fn (Cipi $c) => $c->webhooks()->show('shop'), 'GET', $base.'/apps/shop/webhook', null],
            'webhook auto off' => [fn (Cipi $c) => $c->webhooks()->disableAuto('shop'), 'PUT', $base.'/apps/shop/webhook/auto', '{"auto":false}'],
            'webhook auto on' => [fn (Cipi $c) => $c->webhooks()->enableAuto('shop'), 'PUT', $base.'/apps/shop/webhook/auto', '{"auto":true}'],
            'webhook rotate' => [fn (Cipi $c) => $c->webhooks()->rotate('shop'), 'POST', $base.'/apps/shop/webhook/rotate', null],
            'previews list' => [fn (Cipi $c) => $c->previews()->list(), 'GET', $base.'/previews', null],
            'previews of an app' => [fn (Cipi $c) => $c->previews()->list('shop'), 'GET', $base.'/apps/shop/previews', null],
            'previews create' => [fn (Cipi $c) => $c->previews()->create('shop', 'feature/new-cart'), 'POST', $base.'/apps/shop/previews', '{"branch":"feature/new-cart"}'],
            'previews create options' => [fn (Cipi $c) => $c->previews()->create('shop', 'feature/new-cart', ['db' => 'copy', 'keep' => true, 'deploy' => false]), 'POST', $base.'/apps/shop/previews', '{"branch":"feature/new-cart","db":"copy","deploy":false,"keep":true}'],
            'previews keep' => [fn (Cipi $c) => $c->previews()->keep('shopnewcart7asfy'), 'PUT', $base.'/previews/shopnewcart7asfy/keep', '{"keep":true}'],
            'previews delete' => [fn (Cipi $c) => $c->previews()->delete('shopnewcart7asfy'), 'DELETE', $base.'/previews/shopnewcart7asfy', null],
            'run commands for an app' => [fn (Cipi $c) => $c->run()->commandsFor('blog'), 'GET', $base.'/apps/blog/run-commands', null],
            'logs app' => [fn (Cipi $c) => $c->logs()->get('blog', 'app'), 'GET', $base.'/apps/blog/logs?type=app', null],
            'limits get' => [fn (Cipi $c) => $c->limits()->get('shop'), 'GET', $base.'/apps/shop/limits', null],
            'limits update' => [fn (Cipi $c) => $c->limits()->update('shop', ['fpm_max_children' => 10, 'disk_limit_gb' => null]), 'PUT', $base.'/apps/shop/limits', '{"fpm_max_children":10,"disk_limit_gb":null}'],
            'disable functions list' => [fn (Cipi $c) => $c->disableFunctions()->list('shop'), 'GET', $base.'/apps/shop/disable-functions', null],
            'disable functions add' => [fn (Cipi $c) => $c->disableFunctions()->add('shop', ['exec', 'shell_exec']), 'POST', $base.'/apps/shop/disable-functions', '{"functions":["exec","shell_exec"]}'],
            'php ini server' => [fn (Cipi $c) => $c->phpIni()->server(), 'GET', $base.'/php/ini', null],
            'php ini keys' => [fn (Cipi $c) => $c->phpIni()->keys(), 'GET', $base.'/php/ini/keys', null],
            'php ini set server' => [fn (Cipi $c) => $c->phpIni()->setServer(['upload_max_filesize' => '64M', 'max_input_vars' => 5000, 'display_errors' => false, 'opcache.enable' => true]), 'PUT', $base.'/php/ini', '{"settings":{"upload_max_filesize":"64M","max_input_vars":5000,"display_errors":false,"opcache.enable":true}}'],
            'php ini unset server' => [fn (Cipi $c) => $c->phpIni()->unsetServer(['a' => 'upload_max_filesize', 'b' => 'max_input_vars']), 'DELETE', $base.'/php/ini', '{"keys":["upload_max_filesize","max_input_vars"]}'],
            'php ini app' => [fn (Cipi $c) => $c->phpIni()->app('shop'), 'GET', $base.'/apps/shop/ini', null],
            'php ini set app' => [fn (Cipi $c) => $c->phpIni()->setApp('shop', ['memory_limit' => '512M']), 'PUT', $base.'/apps/shop/ini', '{"settings":{"memory_limit":"512M"}}'],
            'php ini unset app' => [fn (Cipi $c) => $c->phpIni()->unsetApp('shop', ['memory_limit']), 'DELETE', $base.'/apps/shop/ini', '{"keys":["memory_limit"]}'],
            'shield all' => [fn (Cipi $c) => $c->shield()->all(), 'GET', $base.'/shield', null],
            'shield get' => [fn (Cipi $c) => $c->shield()->get('shop'), 'GET', $base.'/apps/shop/shield', null],
            'shield apply' => [fn (Cipi $c) => $c->shield()->apply('shop', ['rate' => [['path' => '/login', 'rate' => '10r/m']]]), 'PUT', $base.'/apps/shop/shield', '{"rules":{"rate":[{"path":"/login","rate":"10r/m"}]}}'],
            'shield harden' => [fn (Cipi $c) => $c->shield()->harden('shop'), 'POST', $base.'/apps/shop/shield/harden', null],
            'shield off' => [fn (Cipi $c) => $c->shield()->off('shop'), 'DELETE', $base.'/apps/shop/shield', null],
            'shield waf events' => [fn (Cipi $c) => $c->shield()->wafEvents('shop', 50, 'blocked', '/blog'), 'GET', $base.'/apps/shop/waf/events?limit=50&action=blocked&path=%2Fblog', null],
            'shield waf top' => [fn (Cipi $c) => $c->shield()->wafTop('shop', '24h'), 'GET', $base.'/apps/shop/waf/top?range=24h', null],
            'shield waf test' => [fn (Cipi $c) => $c->shield()->wafTest('shop', '/blog', 'POST', 'a=1', 'curl/8', '203.0.113.7'), 'POST', $base.'/apps/shop/waf/test', '{"path":"/blog","method":"POST","data":"a=1","agent":"curl/8","ip":"203.0.113.7"}'],
            'waf status' => [fn (Cipi $c) => $c->waf()->status(), 'GET', $base.'/waf', null],
            'waf install' => [fn (Cipi $c) => $c->waf()->install(), 'POST', $base.'/waf/install', null],
            'waf upgrade' => [fn (Cipi $c) => $c->waf()->upgrade(), 'POST', $base.'/waf/upgrade', null],
            'waf restart' => [fn (Cipi $c) => $c->waf()->restart(), 'POST', $base.'/waf/restart', null],
            'waf failure' => [fn (Cipi $c) => $c->waf()->failure('closed'), 'PUT', $base.'/waf/failure', '{"mode":"closed"}'],
            'security scanner all' => [fn (Cipi $c) => $c->securityScanner()->all(), 'GET', $base.'/secscan', null],
            'security scanner status' => [fn (Cipi $c) => $c->securityScanner()->status('shop'), 'GET', $base.'/apps/shop/secscan', null],
            'security scanner enable' => [fn (Cipi $c) => $c->securityScanner()->enable('shop', 'standard', 'weekly', '03:30', 'mon', 'issues', 'high', 'standard', 'on'), 'POST', $base.'/apps/shop/secscan', '{"profile":"standard","schedule":"weekly","at":"03:30","day":"mon","notify":"issues","min_severity":"high","engines":"standard","errors":"on"}'],
            'security scanner set' => [fn (Cipi $c) => $c->securityScanner()->set('shop', ['profile' => 'deep']), 'PUT', $base.'/apps/shop/secscan', '{"settings":{"profile":"deep"}}'],
            'security scanner disable' => [fn (Cipi $c) => $c->securityScanner()->disable('shop', true), 'DELETE', $base.'/apps/shop/secscan', '{"purge":true}'],
            'security scanner scan' => [fn (Cipi $c) => $c->securityScanner()->scan('shop', 'standard', true), 'POST', $base.'/apps/shop/secscan/scan', '{"profile":"standard","pentest_confirmed":true}'],
            'security scanner issues' => [fn (Cipi $c) => $c->securityScanner()->issues('shop', 'open', 'high', 'errors'), 'GET', $base.'/apps/shop/secscan/issues?status=open&severity=high&category=errors', null],
            'security scanner mark issue' => [fn (Cipi $c) => $c->securityScanner()->markIssue('shop', 'SHOP-12', 'ack', 'known'), 'PUT', $base.'/apps/shop/secscan/issues/SHOP-12', '{"status":"ack","note":"known"}'],
            'security scanner reports' => [fn (Cipi $c) => $c->securityScanner()->reports('shop'), 'GET', $base.'/apps/shop/secscan/reports', null],
            'security scanner report' => [fn (Cipi $c) => $c->securityScanner()->report('shop', '20261218-101500'), 'GET', $base.'/apps/shop/secscan/reports/20261218-101500', null],
            'security scanner latest report' => [fn (Cipi $c) => $c->securityScanner()->latestReport('shop'), 'GET', $base.'/apps/shop/secscan/report', null],
            'security scanner report page' => [fn (Cipi $c) => $c->securityScanner()->reportPage('shop', '20261218-101500', 'html'), 'GET', $base.'/apps/shop/secscan/reports/20261218-101500/page?format=html', null],
            'security scanner errors' => [fn (Cipi $c) => $c->securityScanner()->errors('shop'), 'GET', $base.'/apps/shop/secscan/errors', null],
            'security scanner tools' => [fn (Cipi $c) => $c->securityScanner()->tools(), 'GET', $base.'/secscan/tools', null],
            'security scanner install tools' => [fn (Cipi $c) => $c->securityScanner()->installTools('standard'), 'POST', $base.'/secscan/tools/install', '{"engines":"standard"}'],
            'security scanner update tools' => [fn (Cipi $c) => $c->securityScanner()->updateTools(), 'POST', $base.'/secscan/tools/update', null],
            'security scanner set wpscan token' => [fn (Cipi $c) => $c->securityScanner()->setWpscanToken('abcdefghijklmnop1234'), 'PUT', $base.'/secscan/wpscan-token', '{"token":"abcdefghijklmnop1234"}'],
            'security scanner clear wpscan token' => [fn (Cipi $c) => $c->securityScanner()->clearWpscanToken(), 'DELETE', $base.'/secscan/wpscan-token', null],
            'balancers all' => [fn (Cipi $c) => $c->balancers()->all(), 'GET', $base.'/balancers', null],
            'balancers get' => [fn (Cipi $c) => $c->balancers()->get('shoplb'), 'GET', $base.'/balancers/shoplb', null],
            'balancers create' => [fn (Cipi $c) => $c->balancers()->create('shoplb', ['10.0.0.11', '10.0.0.12:8080'], 'shop.example.com', 8443, true, ['www.shop.example.com'], 'https', 'least-conn', '/up', true, true, ['10.0.0.0/8']), 'POST', $base.'/balancers', '{"name":"shoplb","backends":["10.0.0.11","10.0.0.12:8080"],"domain":"shop.example.com","port":8443,"tcp":true,"aliases":["www.shop.example.com"],"scheme":"https","method":"least-conn","health":"/up","health_tcp":true,"proxy_protocol":true,"allow":["10.0.0.0/8"]}'],
            'balancers apply' => [fn (Cipi $c) => $c->balancers()->apply('shoplb', ['method' => 'least-conn']), 'PUT', $base.'/balancers/shoplb', '{"config":{"method":"least-conn"}}'],
            'balancers drain' => [fn (Cipi $c) => $c->balancers()->drain('shoplb', '10.0.0.11'), 'POST', $base.'/balancers/shoplb/backends/10.0.0.11/drain', null],
            'balancers undrain' => [fn (Cipi $c) => $c->balancers()->undrain('shoplb', '10.0.0.11'), 'POST', $base.'/balancers/shoplb/backends/10.0.0.11/undrain', null],
            'balancers maintenance' => [fn (Cipi $c) => $c->balancers()->maintenance('shoplb', true), 'PUT', $base.'/balancers/shoplb/maintenance', '{"enabled":true}'],
            'balancers domain' => [fn (Cipi $c) => $c->balancers()->domain('shoplb', 'shop.example.com', ['www.shop.example.com']), 'PUT', $base.'/balancers/shoplb/domain', '{"domain":"shop.example.com","aliases":["www.shop.example.com"]}'],
            'balancers ssl' => [fn (Cipi $c) => $c->balancers()->ssl('shoplb', 'on'), 'POST', $base.'/balancers/shoplb/ssl', '{"force_https":"on"}'],
            'balancers stats' => [fn (Cipi $c) => $c->balancers()->stats('shoplb', 500), 'GET', $base.'/balancers/shoplb/stats?lines=500', null],
            'balancers check' => [fn (Cipi $c) => $c->balancers()->check('shoplb'), 'POST', $base.'/balancers/shoplb/check', null],
            'balancers delete' => [fn (Cipi $c) => $c->balancers()->delete('shoplb'), 'DELETE', $base.'/balancers/shoplb', null],
            'optimizer all' => [fn (Cipi $c) => $c->optimizer()->all(), 'GET', $base.'/optimizer', null],
            'optimizer engine' => [fn (Cipi $c) => $c->optimizer()->engine(), 'GET', $base.'/optimizer/engine', null],
            'optimizer install engine' => [fn (Cipi $c) => $c->optimizer()->installEngine(), 'POST', $base.'/optimizer/engine/install', null],
            'optimizer status' => [fn (Cipi $c) => $c->optimizer()->status('shop'), 'GET', $base.'/apps/shop/optimizer', null],
            'optimizer rules' => [fn (Cipi $c) => $c->optimizer()->rules('shop'), 'GET', $base.'/apps/shop/optimizer/rules', null],
            'optimizer init' => [fn (Cipi $c) => $c->optimizer()->init('shop'), 'POST', $base.'/apps/shop/optimizer/init', null],
            'optimizer apply' => [fn (Cipi $c) => $c->optimizer()->apply('shop', ['rate' => [['path' => '/login', 'rate' => '10r/m']]]), 'PUT', $base.'/apps/shop/optimizer/rules', '{"rules":{"rate":[{"path":"/login","rate":"10r/m"}]}}'],
            'optimizer set enabled' => [fn (Cipi $c) => $c->optimizer()->setEnabled('shop', true), 'PUT', $base.'/apps/shop/optimizer', '{"enabled":true}'],
            'optimizer preview' => [fn (Cipi $c) => $c->optimizer()->preview('shop', '/blog', ['rate' => [['path' => '/login', 'rate' => '10r/m']]]), 'POST', $base.'/apps/shop/optimizer/preview', '{"path":"/blog","rules":{"rate":[{"path":"/login","rate":"10r/m"}]}}'],
            'optimizer versions' => [fn (Cipi $c) => $c->optimizer()->versions('shop'), 'GET', $base.'/apps/shop/optimizer/versions', null],
            'optimizer rollback' => [fn (Cipi $c) => $c->optimizer()->rollback('shop', 3), 'POST', $base.'/apps/shop/optimizer/rollback', '{"version":3}'],
            'optimizer translations' => [fn (Cipi $c) => $c->optimizer()->translations('shop', 'it'), 'GET', $base.'/apps/shop/optimizer/tm/it', null],
            'optimizer set translations' => [fn (Cipi $c) => $c->optimizer()->setTranslations('shop', 'it', ['Hello' => 'Ciao']), 'PUT', $base.'/apps/shop/optimizer/tm/it', '{"entries":{"Hello":"Ciao"}}'],
            'optimizer missing' => [fn (Cipi $c) => $c->optimizer()->missing('shop', 'it'), 'GET', $base.'/apps/shop/optimizer/missing?lang=it', null],
            'optimizer clear missing' => [fn (Cipi $c) => $c->optimizer()->clearMissing('shop'), 'DELETE', $base.'/apps/shop/optimizer/missing', null],
            'optimizer images' => [fn (Cipi $c) => $c->optimizer()->images('shop', 'webp,avif', 80), 'POST', $base.'/apps/shop/optimizer/images', '{"formats":"webp,avif","quality":80}'],
            'traffic all' => [fn (Cipi $c) => $c->traffic()->all('7d'), 'GET', $base.'/traffic?range=7d', null],
            'traffic app' => [fn (Cipi $c) => $c->traffic()->app('shop', '7d', 20), 'GET', $base.'/apps/shop/traffic?range=7d&top=20', null],
            'traffic timing' => [fn (Cipi $c) => $c->traffic()->timing(), 'GET', $base.'/traffic/timing', null],
            'traffic set timing' => [fn (Cipi $c) => $c->traffic()->setTiming(true), 'PUT', $base.'/traffic/timing', '{"enabled":true}'],
            'analytics all' => [fn (Cipi $c) => $c->analytics()->all(), 'GET', $base.'/analytics', null],
            'analytics get' => [fn (Cipi $c) => $c->analytics()->get('shop', '30d', null, null, 20), 'GET', $base.'/apps/shop/analytics?range=30d&top=20', null],
            'analytics enable' => [fn (Cipi $c) => $c->analytics()->enable('shop', 12, 7, 30, true), 'POST', $base.'/apps/shop/analytics', '{"retention":12,"ip_days":7,"returning_days":30,"anonymize":true}'],
            'analytics set' => [fn (Cipi $c) => $c->analytics()->set('shop', ['retention' => 12]), 'PUT', $base.'/apps/shop/analytics', '{"settings":{"retention":12}}'],
            'analytics disable' => [fn (Cipi $c) => $c->analytics()->disable('shop', true), 'DELETE', $base.'/apps/shop/analytics', '{"purge":true}'],
            'analytics purge' => [fn (Cipi $c) => $c->analytics()->purge('shop', '2026-01-01'), 'POST', $base.'/apps/shop/analytics/purge', '{"before":"2026-01-01"}'],
            'analytics geo' => [fn (Cipi $c) => $c->analytics()->geo(), 'GET', $base.'/analytics/geo', null],
            'analytics update geo' => [fn (Cipi $c) => $c->analytics()->updateGeo(), 'POST', $base.'/analytics/geo/update', null],
            'swap get' => [fn (Cipi $c) => $c->swap()->get(), 'GET', $base.'/swap', null],
            'swap resize' => [fn (Cipi $c) => $c->swap()->resize('2G'), 'PUT', $base.'/swap/size', '{"size":"2G"}'],
            'swap set enabled' => [fn (Cipi $c) => $c->swap()->setEnabled(true), 'PUT', $base.'/swap', '{"enabled":true}'],
            'swap swappiness' => [fn (Cipi $c) => $c->swap()->swappiness(10), 'PUT', $base.'/swap/swappiness', '{"value":10}'],
            'pitr status' => [fn (Cipi $c) => $c->pitr()->status(), 'GET', $base.'/dbs/pitr', null],
            'pitr enable' => [fn (Cipi $c) => $c->pitr()->enable(7), 'POST', $base.'/dbs/pitr', '{"days":7}'],
            'pitr disable' => [fn (Cipi $c) => $c->pitr()->disable(true), 'DELETE', $base.'/dbs/pitr', '{"restart":true}'],
            'pitr base' => [fn (Cipi $c) => $c->pitr()->base('shop_db'), 'POST', $base.'/dbs/pitr/base', '{"database":"shop_db"}'],
            'pitr points' => [fn (Cipi $c) => $c->pitr()->points('shop_db'), 'GET', $base.'/dbs/shop_db/pitr', null],
            'pitr recover' => [fn (Cipi $c) => $c->pitr()->recover('shop_db', '2026-12-18 14:30:00', null, 'shop_before', true), 'POST', $base.'/dbs/shop_db/pitr/recover', '{"to":"2026-12-18 14:30:00","as":"shop_before","skip_refused":true}'],
            'slow queries status' => [fn (Cipi $c) => $c->slowQueries()->status(), 'GET', $base.'/dbs/slowlog', null],
            'slow queries enable' => [fn (Cipi $c) => $c->slowQueries()->enable('0.5', true), 'PUT', $base.'/dbs/slowlog', '{"seconds":"0.5","no_index":true}'],
            'slow queries disable' => [fn (Cipi $c) => $c->slowQueries()->disable(), 'DELETE', $base.'/dbs/slowlog', null],
            'slow queries digest' => [fn (Cipi $c) => $c->slowQueries()->digest('shop', 'shop_db', '24h', 20), 'GET', $base.'/dbs/slowlog/digest?app=shop&db=shop_db&range=24h&top=20', null],
            'slow queries clear' => [fn (Cipi $c) => $c->slowQueries()->clear(), 'POST', $base.'/dbs/slowlog/clear', null],
            'wordpress all' => [fn (Cipi $c) => $c->wordpress()->all(), 'GET', $base.'/wordpress', null],
            'wordpress status' => [fn (Cipi $c) => $c->wordpress()->status('shop'), 'GET', $base.'/apps/shop/wordpress', null],
            'wordpress update' => [fn (Cipi $c) => $c->wordpress()->update('shop', 'plugins', ['akismet'], true), 'POST', $base.'/apps/shop/wordpress/update', '{"what":"plugins","only":["akismet"],"no_snapshot":true}'],
            'wordpress update database' => [fn (Cipi $c) => $c->wordpress()->updateDatabase('shop'), 'POST', $base.'/apps/shop/wordpress/update-db', null],
            'wordpress snapshots' => [fn (Cipi $c) => $c->wordpress()->snapshots('shop'), 'GET', $base.'/apps/shop/wordpress/snapshots', null],
            'wordpress rollback' => [fn (Cipi $c) => $c->wordpress()->rollback('shop', '20261218-090000'), 'POST', $base.'/apps/shop/wordpress/rollback', '{"snapshot":"20261218-090000"}'],
            'wordpress login' => [fn (Cipi $c) => $c->wordpress()->login('shop', 'admin'), 'POST', $base.'/apps/shop/wordpress/login', '{"user":"admin"}'],
            'docker all' => [fn (Cipi $c) => $c->docker()->all(), 'GET', $base.'/docker', null],
            'docker presets' => [fn (Cipi $c) => $c->docker()->presets(), 'GET', $base.'/docker/presets', null],
            'docker install' => [fn (Cipi $c) => $c->docker()->install(), 'POST', $base.'/docker/install', null],
            'docker add' => [fn (Cipi $c) => $c->docker()->add('mail', 'mailpit', 'v1.21', '256m', '0.5', 'shop', ['TZ' => 'Europe/Rome']), 'POST', $base.'/docker/services', '{"name":"mail","preset":"mailpit","tag":"v1.21","memory":"256m","cpus":"0.5","app":"shop","env":{"TZ":"Europe/Rome"}}'],
            'docker get' => [fn (Cipi $c) => $c->docker()->get('mail'), 'GET', $base.'/docker/services/mail', null],
            'docker env' => [fn (Cipi $c) => $c->docker()->env('mail'), 'GET', $base.'/docker/services/mail/env', null],
            'docker start' => [fn (Cipi $c) => $c->docker()->start('mail'), 'POST', $base.'/docker/services/mail/start', null],
            'docker stop' => [fn (Cipi $c) => $c->docker()->stop('mail'), 'POST', $base.'/docker/services/mail/stop', null],
            'docker restart' => [fn (Cipi $c) => $c->docker()->restart('mail'), 'POST', $base.'/docker/services/mail/restart', null],
            'docker logs' => [fn (Cipi $c) => $c->docker()->logs('mail', 500), 'GET', $base.'/docker/services/mail/logs?lines=500', null],
            'docker logs container' => [fn (Cipi $c) => $c->docker()->logs('shop', container: 'web'), 'GET', $base.'/docker/services/shop/logs?container=web', null],
            'docker add image' => [fn (Cipi $c) => $c->docker()->addImage('worker', 'ghcr.io/acme/worker:1.4', [9000, 9001], '/data', 'worker --queue=high', '1g'), 'POST', $base.'/docker/services', '{"name":"worker","image":"ghcr.io/acme/worker:1.4","port":"9000,9001","volume":"/data","command":"worker --queue=high","memory":"1g"}'],
            'docker add git' => [fn (Cipi $c) => $c->docker()->addFromGit('stack', 'git@github.com:acme/stack.git', 'main', 'deploy', env: ['DB_PASS' => 's3cret']), 'POST', $base.'/docker/services', '{"name":"stack","git":"git@github.com:acme/stack.git","branch":"main","path":"deploy","env":{"DB_PASS":"s3cret"}}'],
            'docker stage' => [fn (Cipi $c) => $c->docker()->stage('shop', "services:\n  web: {image: nginx}\n"), 'PUT', $base.'/docker/staged/shop', '{"compose":"services:\\n  web: {image: nginx}\\n"}'],
            'docker add staged' => [fn (Cipi $c) => $c->docker()->addStaged('shop', app: 'shop'), 'POST', $base.'/docker/services', '{"name":"shop","staged":true,"app":"shop"}'],
            'docker deploy key' => [fn (Cipi $c) => $c->docker()->deployKey('stack'), 'POST', $base.'/docker/keys/stack', null],
            'docker login' => [fn (Cipi $c) => $c->docker()->login('ghcr.io', 'andrea', 'tok3n'), 'PUT', $base.'/docker/registries/ghcr.io', '{"username":"andrea","password":"tok3n"}'],
            'docker logout' => [fn (Cipi $c) => $c->docker()->logout('ghcr.io'), 'DELETE', $base.'/docker/registries/ghcr.io', null],
            'docker pull' => [fn (Cipi $c) => $c->docker()->pull('mail'), 'POST', $base.'/docker/services/mail/pull', null],
            'docker remove' => [fn (Cipi $c) => $c->docker()->remove('mail', true), 'DELETE', $base.'/docker/services/mail', '{"purge":true}'],
            'mailer status' => [fn (Cipi $c) => $c->mailer()->status(), 'GET', $base.'/mailer', null],
            'mailer check' => [fn (Cipi $c) => $c->mailer()->check('shop.example.com'), 'GET', $base.'/mailer/check?domain=shop.example.com', null],
            'mailer install' => [fn (Cipi $c) => $c->mailer()->install('mail.example.com', 8443, '465'), 'POST', $base.'/mailer/install', '{"hostname":"mail.example.com","port":8443,"implicit":"465"}'],
            'mailer port' => [fn (Cipi $c) => $c->mailer()->port(2525, '465'), 'PUT', $base.'/mailer/port', '{"port":2525,"implicit":"465"}'],
            'mailer restrict access' => [fn (Cipi $c) => $c->mailer()->restrictAccess(['10.0.0.5', '10.1.0.0/16']), 'PUT', $base.'/mailer/access', '{"addresses":["10.0.0.5","10.1.0.0/16"]}'],
            'mailer open access' => [fn (Cipi $c) => $c->mailer()->openAccess(), 'DELETE', $base.'/mailer/access', null],
            'mailer set enabled' => [fn (Cipi $c) => $c->mailer()->setEnabled(true), 'PUT', $base.'/mailer/enabled', '{"enabled":true}'],
            'mailer tls' => [fn (Cipi $c) => $c->mailer()->tls(), 'POST', $base.'/mailer/tls', null],
            'mailer domains' => [fn (Cipi $c) => $c->mailer()->domains(), 'GET', $base.'/mailer/domains', null],
            'mailer add domain' => [fn (Cipi $c) => $c->mailer()->addDomain('shop.example.com', 50, 'cipi'), 'POST', $base.'/mailer/domains', '{"domain":"shop.example.com","limit":50,"selector":"cipi"}'],
            'mailer domain' => [fn (Cipi $c) => $c->mailer()->domain('shop.example.com'), 'GET', $base.'/mailer/domains/shop.example.com', null],
            'mailer domain limit' => [fn (Cipi $c) => $c->mailer()->domainLimit('shop.example.com', 50), 'PUT', $base.'/mailer/domains/shop.example.com/limit', '{"limit":50}'],
            'mailer rotate key' => [fn (Cipi $c) => $c->mailer()->rotateKey('shop.example.com'), 'POST', $base.'/mailer/domains/shop.example.com/rotate', null],
            'mailer remove domain' => [fn (Cipi $c) => $c->mailer()->removeDomain('shop.example.com'), 'DELETE', $base.'/mailer/domains/shop.example.com', null],
            'mailer users' => [fn (Cipi $c) => $c->mailer()->users(), 'GET', $base.'/mailer/users', null],
            'mailer add user' => [fn (Cipi $c) => $c->mailer()->addUser('news@shop.example.com', 50), 'POST', $base.'/mailer/users', '{"user":"news@shop.example.com","limit":50}'],
            'mailer reset password' => [fn (Cipi $c) => $c->mailer()->resetPassword('news@shop.example.com'), 'POST', $base.'/mailer/users/news%40shop.example.com/password', null],
            'mailer remove user' => [fn (Cipi $c) => $c->mailer()->removeUser('news@shop.example.com'), 'DELETE', $base.'/mailer/users/news%40shop.example.com', null],
            'mailer relay' => [fn (Cipi $c) => $c->mailer()->relay('smtp.relay.example.com', 'apikey', 'relay-secret', 2525), 'PUT', $base.'/mailer/relay', '{"host":"smtp.relay.example.com","user":"apikey","password":"relay-secret","port":2525}'],
            'mailer relay off' => [fn (Cipi $c) => $c->mailer()->relayOff(), 'DELETE', $base.'/mailer/relay', null],
            'mailer test' => [fn (Cipi $c) => $c->mailer()->test('hello@shop.example.com', 'someone@example.net'), 'POST', $base.'/mailer/test', '{"from":"hello@shop.example.com","to":"someone@example.net"}'],
            'mailer queue' => [fn (Cipi $c) => $c->mailer()->queue(), 'GET', $base.'/mailer/queue', null],
            'mailer flush queue' => [fn (Cipi $c) => $c->mailer()->flushQueue(), 'POST', $base.'/mailer/queue/flush', null],
            'mailer delete queued' => [fn (Cipi $c) => $c->mailer()->deleteQueued('4F2B1C0A9D'), 'DELETE', $base.'/mailer/queue/4F2B1C0A9D', null],
            'mailer clear queue' => [fn (Cipi $c) => $c->mailer()->clearQueue(), 'DELETE', $base.'/mailer/queue', null],
            'mailer log' => [fn (Cipi $c) => $c->mailer()->log(500, 'shop.example.com', 48), 'GET', $base.'/mailer/log?lines=500&domain=shop.example.com&hours=48', null],
            'storage status' => [fn (Cipi $c) => $c->storage()->status(), 'GET', $base.'/storage', null],
            'storage install' => [fn (Cipi $c) => $c->storage()->install(), 'POST', $base.'/storage/install', null],
            'storage buckets' => [fn (Cipi $c) => $c->storage()->buckets(), 'GET', $base.'/storage/buckets', null],
            'storage create bucket' => [fn (Cipi $c) => $c->storage()->createBucket('media', '5G', 100000), 'POST', $base.'/storage/buckets', '{"name":"media","quota":"5G","max_objects":100000}'],
            'storage bucket' => [fn (Cipi $c) => $c->storage()->bucket('media'), 'GET', $base.'/storage/buckets/media', null],
            'storage quota' => [fn (Cipi $c) => $c->storage()->quota('media', '5G', 'none'), 'PUT', $base.'/storage/buckets/media/quota', '{"quota":"5G","max_objects":"none"}'],
            'storage delete bucket' => [fn (Cipi $c) => $c->storage()->deleteBucket('media'), 'DELETE', $base.'/storage/buckets/media', null],
            'storage keys' => [fn (Cipi $c) => $c->storage()->keys(), 'GET', $base.'/storage/keys', null],
            'storage create key' => [fn (Cipi $c) => $c->storage()->createKey('uploads'), 'POST', $base.'/storage/keys', '{"name":"uploads"}'],
            'storage key' => [fn (Cipi $c) => $c->storage()->key('uploads'), 'GET', $base.'/storage/keys/uploads', null],
            'storage delete key' => [fn (Cipi $c) => $c->storage()->deleteKey('uploads'), 'DELETE', $base.'/storage/keys/uploads', null],
            'storage allow' => [fn (Cipi $c) => $c->storage()->allow('media', 'uploads', 'read'), 'PUT', $base.'/storage/buckets/media/keys/uploads', '{"scope":"read"}'],
            'storage deny' => [fn (Cipi $c) => $c->storage()->deny('media', 'uploads'), 'DELETE', $base.'/storage/buckets/media/keys/uploads', null],
            'storage link' => [fn (Cipi $c) => $c->storage()->link('media', 'shop', 'read', true), 'PUT', $base.'/storage/buckets/media/apps/shop', '{"scope":"read","no_env":true}'],
            'storage unlink' => [fn (Cipi $c) => $c->storage()->unlink('media', 'shop'), 'DELETE', $base.'/storage/buckets/media/apps/shop', null],
            'storage lifecycle' => [fn (Cipi $c) => $c->storage()->lifecycle('media', 30, 'tmp/', 7), 'PUT', $base.'/storage/buckets/media/lifecycle', '{"expire_days":30,"prefix":"tmp/","abort_days":7}'],
            'storage lifecycle off' => [fn (Cipi $c) => $c->storage()->lifecycleOff('media'), 'DELETE', $base.'/storage/buckets/media/lifecycle', null],
            'storage cors' => [fn (Cipi $c) => $c->storage()->cors('media', ['https://app.example.com']), 'PUT', $base.'/storage/buckets/media/cors', '{"origins":["https://app.example.com"]}'],
            'storage cors off' => [fn (Cipi $c) => $c->storage()->corsOff('media'), 'DELETE', $base.'/storage/buckets/media/cors', null],
            'storage make public' => [fn (Cipi $c) => $c->storage()->makePublic('media', 'shop.example.com'), 'PUT', $base.'/storage/buckets/media/public', '{"domain":"shop.example.com"}'],
            'storage make private' => [fn (Cipi $c) => $c->storage()->makePrivate('media'), 'DELETE', $base.'/storage/buckets/media/public', null],
            'storage endpoint' => [fn (Cipi $c) => $c->storage()->endpoint('shop.example.com'), 'PUT', $base.'/storage/endpoint', '{"domain":"shop.example.com"}'],
            'storage endpoint off' => [fn (Cipi $c) => $c->storage()->endpointOff(), 'DELETE', $base.'/storage/endpoint', null],
            'encryption status' => [fn (Cipi $c) => $c->encryption()->status(), 'GET', $base.'/encryption', null],
            'ssh port get' => [fn (Cipi $c) => $c->sshPort()->get(), 'GET', $base.'/ssh/port', null],
            'ssh port move' => [fn (Cipi $c) => $c->sshPort()->move(2222), 'PUT', $base.'/ssh/port', '{"port":2222}'],
            'ssh port confirm' => [fn (Cipi $c) => $c->sshPort()->confirm(), 'POST', $base.'/ssh/port/confirm', null],
            'ssh port revert' => [fn (Cipi $c) => $c->sshPort()->revert(), 'POST', $base.'/ssh/port/revert', null],
            'real ip sources' => [fn (Cipi $c) => $c->realIp()->sources(), 'GET', $base.'/firewall/real-ip/sources', null],
            'real ip proxy' => [fn (Cipi $c) => $c->realIp()->proxy(['10.0.0.5', '10.1.0.0/16'], 'X-Real-IP'), 'PUT', $base.'/firewall/real-ip/proxy', '{"addresses":["10.0.0.5","10.1.0.0/16"],"header":"X-Real-IP"}'],
            'real ip tunnel' => [fn (Cipi $c) => $c->realIp()->tunnel('X-Real-IP'), 'PUT', $base.'/firewall/real-ip/tunnel', '{"header":"X-Real-IP"}'],
            'real ip cdn' => [fn (Cipi $c) => $c->realIp()->cdn('bunny'), 'PUT', $base.'/firewall/real-ip/cdn', '{"cdn":"bunny"}'],
            'real ip url' => [fn (Cipi $c) => $c->realIp()->url('https://lb.example.com/ips.txt', 'X-Real-IP'), 'PUT', $base.'/firewall/real-ip/url', '{"url":"https://lb.example.com/ips.txt","header":"X-Real-IP"}'],
            'real ip proxy protocol' => [fn (Cipi $c) => $c->realIp()->proxyProtocol(['10.0.0.5', '10.1.0.0/16'], 8443), 'PUT', $base.'/firewall/real-ip/proxy-protocol', '{"addresses":["10.0.0.5","10.1.0.0/16"],"port":8443}'],
            'log forwarding status' => [fn (Cipi $c) => $c->logForwarding()->status(), 'GET', $base.'/logs/forward', null],
            'log forwarding test' => [fn (Cipi $c) => $c->logForwarding()->test(), 'POST', $base.'/logs/forward/test', null],
            'cache params' => [fn (Cipi $c) => $c->cache()->params('shop', ['aff_id', 'ref']), 'PUT', $base.'/apps/shop/cache/params', '{"params":["aff_id","ref"]}'],
            'cache warm' => [fn (Cipi $c) => $c->cache()->warm('shop', true, 50), 'PUT', $base.'/apps/shop/cache/warm', '{"enabled":true,"max":50}'],
            'cache warm now' => [fn (Cipi $c) => $c->cache()->warmNow('shop'), 'POST', $base.'/apps/shop/cache/warm', null],
            'sbom cyclonedx' => [fn (Cipi $c) => $c->sbom()->cyclonedx('shop'), 'GET', $base.'/apps/shop/sbom?format=cyclonedx', null],
            'sbom spdx, dev, a release' => [fn (Cipi $c) => $c->sbom()->spdx('shop', true, '20261209101500'), 'GET', $base.'/apps/shop/sbom?format=spdx&dev=1&release=20261209101500', null],
            'sbom summary' => [fn (Cipi $c) => $c->sbom()->summary('blog'), 'GET', $base.'/apps/blog/sbom?format=summary', null],
            'audit log' => [fn (Cipi $c) => $c->auditLog()->list(['days' => 30, 'app' => 'shop', 'status' => '4xx']), 'GET', $base.'/audit-log?days=30&app=shop&status=4xx', null],
            'audit log default' => [fn (Cipi $c) => $c->auditLog()->list(), 'GET', $base.'/audit-log', null],
            'audit log verify' => [fn (Cipi $c) => $c->auditLog()->verify(), 'GET', $base.'/audit-log/verify', null],
            'audit log of the server' => [fn (Cipi $c) => $c->auditLog()->server(['days' => 7]), 'GET', $base.'/audit-log?source=server&days=7', null],
            'audit log without who opened it' => [fn (Cipi $c) => $c->auditLog()->list(['source' => 'all', 'include_audit_reads' => false, 'event' => 'cli.action']), 'GET', $base.'/audit-log?source=all&include_audit_reads=0&event=cli.action', null],
            'aws server' => [fn (Cipi $c) => $c->aws()->server(), 'GET', $base.'/aws', null],
            'aws policy' => [fn (Cipi $c) => $c->aws()->policy(), 'GET', $base.'/aws/policy', null],
            'aws install' => [fn (Cipi $c) => $c->aws()->install(), 'POST', $base.'/aws/install', null],
            'aws of an app' => [fn (Cipi $c) => $c->aws()->get('shop'), 'GET', $base.'/apps/shop/aws', null],
            'aws doctor' => [fn (Cipi $c) => $c->aws()->doctor('shop'), 'GET', $base.'/apps/shop/aws/doctor', null],
            'aws mail on' => [fn (Cipi $c) => $c->aws()->enableMail('shop', 'example.com'), 'POST', $base.'/apps/shop/aws/mail', '{"domain":"example.com"}'],
            'aws mail on, forced' => [fn (Cipi $c) => $c->aws()->enableMail('shop', 'example.com', force: true), 'POST', $base.'/apps/shop/aws/mail', '{"domain":"example.com","force":true}'],
            'aws mail off' => [fn (Cipi $c) => $c->aws()->disableMail('shop'), 'DELETE', $base.'/apps/shop/aws/mail', null],
            'aws storage on, private' => [fn (Cipi $c) => $c->aws()->enableStorage('shop'), 'POST', $base.'/apps/shop/aws/storage', '{"public":[]}'],
            'aws storage on, public prefixes' => [fn (Cipi $c) => $c->aws()->enableStorage('shop', ['avatars/', 'media/'], true), 'POST', $base.'/apps/shop/aws/storage', '{"public":["avatars/","media/"],"force":true}'],
            'aws storage off' => [fn (Cipi $c) => $c->aws()->disableStorage('shop'), 'DELETE', $base.'/apps/shop/aws/storage', null],
            'aws storage sync' => [fn (Cipi $c) => $c->aws()->sync('shop', 'storage/app/public', 'media/'), 'POST', $base.'/apps/shop/aws/storage/sync', '{"from":"storage/app/public","to":"media/"}'],
            'aws storage sync, WordPress default' => [fn (Cipi $c) => $c->aws()->sync('blog'), 'POST', $base.'/apps/blog/aws/storage/sync', null],
            'aws key rotate' => [fn (Cipi $c) => $c->aws()->rotateKey('shop'), 'POST', $base.'/apps/shop/aws/keys/rotate', null],
            'aws instances' => [fn (Cipi $c) => $c->aws()->instances(), 'GET', $base.'/aws/instances', null],
            'aws database on' => [fn (Cipi $c) => $c->aws()->enableDatabase('shop'), 'POST', $base.'/apps/shop/aws/database', null],
            'aws database on, dedicated' => [fn (Cipi $c) => $c->aws()->enableDatabase('shop', dedicated: true, class: 'db.t4g.small', storage: 50, replace: true), 'POST', $base.'/apps/shop/aws/database', '{"class":"db.t4g.small","storage":50,"dedicated":true,"replace":true}'],
            'aws database on, no copy, forced' => [fn (Cipi $c) => $c->aws()->enableDatabase('blog', copy: false, force: true), 'POST', $base.'/apps/blog/aws/database', '{"copy":false,"force":true}'],
            'aws database off' => [fn (Cipi $c) => $c->aws()->disableDatabase('shop'), 'DELETE', $base.'/apps/shop/aws/database', '{"yes":true}'],
            'aws cache on' => [fn (Cipi $c) => $c->aws()->enableCache('shop'), 'POST', $base.'/apps/shop/aws/cache', null],
            'aws cache on, sessions, dedicated' => [fn (Cipi $c) => $c->aws()->enableCache('shop', true, 'cache.t4g.small', true), 'POST', $base.'/apps/shop/aws/cache', '{"class":"cache.t4g.small","sessions":true,"dedicated":true}'],
            'aws cache on, sessions off' => [fn (Cipi $c) => $c->aws()->enableCache('shop', sessions: false), 'POST', $base.'/apps/shop/aws/cache', '{"sessions":false}'],
            'aws cache off' => [fn (Cipi $c) => $c->aws()->disableCache('shop'), 'DELETE', $base.'/apps/shop/aws/cache', null],
            'aws queues on' => [fn (Cipi $c) => $c->aws()->enableQueues('shop', ['default', 'pdf', 'default']), 'POST', $base.'/apps/shop/aws/queues', '{"names":["default","pdf"]}'],
            'aws queues off' => [fn (Cipi $c) => $c->aws()->disableQueues('shop'), 'DELETE', $base.'/apps/shop/aws/queues', null],
            'serverless server' => [fn (Cipi $c) => $c->serverless()->server(), 'GET', $base.'/serverless', null],
            'serverless setup' => [fn (Cipi $c) => $c->serverless()->setup(), 'POST', $base.'/serverless/setup', null],
            'serverless setup, NAT gateway' => [fn (Cipi $c) => $c->serverless()->setup('gateway'), 'POST', $base.'/serverless/setup', '{"nat":"gateway"}'],
            'serverless of an app' => [fn (Cipi $c) => $c->serverless()->get('shop'), 'GET', $base.'/apps/shop/serverless', null],
            'serverless doctor' => [fn (Cipi $c) => $c->serverless()->doctor('shop'), 'GET', $base.'/apps/shop/serverless/doctor', null],
            'serverless doctor, primary' => [fn (Cipi $c) => $c->serverless()->doctor('shop', primary: true), 'GET', $base.'/apps/shop/serverless/doctor?mode=primary', null],
            'serverless logs' => [fn (Cipi $c) => $c->serverless()->logs('shop', '2h', 'artisan'), 'GET', $base.'/apps/shop/serverless/logs?since=2h&function=artisan', null],
            'serverless eject' => [fn (Cipi $c) => $c->serverless()->eject('shop'), 'GET', $base.'/apps/shop/serverless/eject', null],
            'serverless offload' => [fn (Cipi $c) => $c->serverless()->enableOffload('shop', ['/pdf/', '/exports/'], memory: 2048), 'POST', $base.'/apps/shop/serverless', '{"mode":"offload","routes":["/pdf/","/exports/"],"memory":2048}'],
            'serverless primary' => [fn (Cipi $c) => $c->serverless()->enablePrimary('shop', ['build'], [], 'origin.example.com', timeout: 25), 'POST', $base.'/apps/shop/serverless', '{"mode":"primary","assets":["build"],"origin":"origin.example.com","timeout":25,"routes_vps":[]}'],
            'serverless primary, settings kept' => [fn (Cipi $c) => $c->serverless()->enablePrimary('shop'), 'POST', $base.'/apps/shop/serverless', '{"mode":"primary"}'],
            'serverless off' => [fn (Cipi $c) => $c->serverless()->disable('shop'), 'DELETE', $base.'/apps/shop/serverless', null],
            'serverless deploy' => [fn (Cipi $c) => $c->serverless()->deploy('shop'), 'POST', $base.'/apps/shop/serverless/deploy', null],
            'serverless deploy, forced' => [fn (Cipi $c) => $c->serverless()->deploy('shop', force: true), 'POST', $base.'/apps/shop/serverless/deploy', '{"force":true}'],
            'serverless env sync' => [fn (Cipi $c) => $c->serverless()->syncEnv('shop'), 'POST', $base.'/apps/shop/serverless/env/sync', null],
            'serverless cutover' => [fn (Cipi $c) => $c->serverless()->cutover('shop'), 'POST', $base.'/apps/shop/serverless/cutover', null],
            'serverless failback' => [fn (Cipi $c) => $c->serverless()->failback('shop'), 'POST', $base.'/apps/shop/serverless/failback', null],
            'bans: where an address is banned' => [fn (Cipi $c) => $c->bans()->check('203.0.113.7'), 'GET', $base.'/firewall/bans/203.0.113.7', null],
            'bans: where an IPv6 address is banned' => [fn (Cipi $c) => $c->bans()->check('2001:db8::7'), 'GET', $base.'/firewall/bans/2001%3Adb8%3A%3A7', null],
            'bans: lift every ban' => [fn (Cipi $c) => $c->bans()->lift('203.0.113.7'), 'DELETE', $base.'/firewall/bans', '{"ip":"203.0.113.7"}'],
            'bans: lift the repeat offenders ban only' => [fn (Cipi $c) => $c->bans()->lift('203.0.113.7', from: 'recidive'), 'DELETE', $base.'/firewall/bans', '{"ip":"203.0.113.7","from":"recidive"}'],
            'bans: lift a CrowdSec range' => [fn (Cipi $c) => $c->bans()->lift('203.0.113.0/24', 'crowdsec'), 'DELETE', $base.'/firewall/bans', '{"ip":"203.0.113.0/24","from":"crowdsec"}'],
            'yml status' => [fn (Cipi $c) => $c->yml()->status('shop'), 'GET', $base.'/apps/shop/yml', null],
            'yml apply' => [fn (Cipi $c) => $c->yml()->apply('shop'), 'POST', $base.'/apps/shop/yml/apply', null],
            'yml auto enable' => [fn (Cipi $c) => $c->yml()->enableAuto('shop'), 'POST', $base.'/apps/shop/yml/auto/enable', null],
            'yml auto disable' => [fn (Cipi $c) => $c->yml()->disableAuto('shop'), 'POST', $base.'/apps/shop/yml/auto/disable', null],
            'env merge' => [fn (Cipi $c) => $c->env()->update('shop', ['APP_ENV' => 'production'], ['DEBUG']), 'PUT', $base.'/apps/shop/env', '{"set":{"APP_ENV":"production"},"unset":["DEBUG"]}'],
            'env empty set' => [fn (Cipi $c) => $c->env()->update('shop'), 'PUT', $base.'/apps/shop/env', '{"set":{},"unset":[]}'],
            'env merge and order' => [fn (Cipi $c) => $c->env()->update('shop', ['MAIL_HOST' => 'smtp.test'], [], ['APP_NAME', 'MAIL_HOST', 'APP_ENV']), 'PUT', $base.'/apps/shop/env', '{"set":{"MAIL_HOST":"smtp.test"},"unset":[],"order":["APP_NAME","MAIL_HOST","APP_ENV"]}'],
            'env reorder' => [fn (Cipi $c) => $c->env()->reorder('shop', ['APP_ENV', 'APP_NAME']), 'PUT', $base.'/apps/shop/env', '{"set":{},"unset":[],"order":["APP_ENV","APP_NAME"]}'],
            'auth replace' => [fn (Cipi $c) => $c->authJson()->replace('shop', ['http-basic' => ['example.com' => ['user' => 'a']]]), 'PUT', $base.'/apps/shop/auth', '{"http-basic":{"example.com":{"user":"a"}}}'],
            'logs' => [fn (Cipi $c) => $c->logs()->get('shop', 'laravel', 2, 50), 'GET', $base.'/apps/shop/logs?type=laravel&page=2&per_page=50', null],
            'alias' => [fn (Cipi $c) => $c->aliases()->add('shop', 'www.shop.test'), 'POST', $base.'/apps/shop/aliases/www.shop.test', null],
            'redirect remove' => [fn (Cipi $c) => $c->redirects()->remove('shop', '/blog/'), 'DELETE', $base.'/apps/shop/redirects', '{"from":"/blog/"}'],
            'proxy add' => [fn (Cipi $c) => $c->proxies()->add('shop', '/api/', 'http://127.0.0.1:3000', true), 'POST', $base.'/apps/shop/proxies', '{"prefix":"/api/","upstream":"http://127.0.0.1:3000","strip_prefix":true}'],
            'deploy audit' => [fn (Cipi $c) => $c->deploys()->audit('shop', 7), 'GET', $base.'/apps/shop/deploy/audit?days=7', null],
            'db create' => [fn (Cipi $c) => $c->databases()->create('shop', 'pgsql'), 'POST', $base.'/dbs', '{"name":"shop","engine":"pgsql"}'],
            'db backup' => [fn (Cipi $c) => $c->databases()->backup('shop'), 'POST', $base.'/dbs/shop/backup', null],
            'ssh remove' => [fn (Cipi $c) => $c->ssh()->remove(3), 'DELETE', $base.'/ssh/keys/3', null],
            'service restart' => [fn (Cipi $c) => $c->services()->restart('php8.3-fpm'), 'POST', $base.'/services/php8.3-fpm/restart', null],
            'ip replace' => [fn (Cipi $c) => $c->ipWhitelist()->replace(['203.0.113.4'], true), 'PUT', $base.'/ip-whitelist', '{"entries":["203.0.113.4"],"ensure_client_ip":true}'],
            'node runtimes' => [fn (Cipi $c) => $c->node()->runtimes(), 'GET', $base.'/node', null],
            'search' => [fn (Cipi $c) => $c->search()->enable('shop'), 'POST', $base.'/apps/shop/search/enable', null],
            'ssl install' => [fn (Cipi $c) => $c->ssl()->install('shop'), 'POST', $base.'/apps/shop/ssl', null],
            'ssl install dns' => [fn (Cipi $c) => $c->ssl()->install('shop', dns: 'cloudflare', account: 'prod', wildcard: false), 'POST', $base.'/apps/shop/ssl', '{"dns":"cloudflare","account":"prod","wildcard":false}'],
            'ssl install over a certificate of your own' => [fn (Cipi $c) => $c->ssl()->install('shop', replaceCustom: true), 'POST', $base.'/apps/shop/ssl', '{"replace_custom":true}'],
            'ssl custom show' => [fn (Cipi $c) => $c->ssl()->custom('shop'), 'GET', $base.'/apps/shop/ssl/custom', null],
            'ssl custom install' => [fn (Cipi $c) => $c->ssl()->installCustom('shop', "-----BEGIN CERTIFICATE-----\nAAA\n-----END CERTIFICATE-----\n", "-----BEGIN PRIVATE KEY-----\nBBB\n-----END PRIVATE KEY-----\n"), 'PUT', $base.'/apps/shop/ssl/custom', '{"certificate":"-----BEGIN CERTIFICATE-----\nAAA\n-----END CERTIFICATE-----\n","private_key":"-----BEGIN PRIVATE KEY-----\nBBB\n-----END PRIVATE KEY-----\n"}'],
            'ssl custom install, the chain apart' => [fn (Cipi $c) => $c->ssl()->installCustom('shop', '-----BEGIN CERTIFICATE-----', '-----BEGIN PRIVATE KEY-----', '-----BEGIN CERTIFICATE-----'), 'PUT', $base.'/apps/shop/ssl/custom', '{"certificate":"-----BEGIN CERTIFICATE-----","private_key":"-----BEGIN PRIVATE KEY-----","chain":"-----BEGIN CERTIFICATE-----"}'],
            'ssl custom remove' => [fn (Cipi $c) => $c->ssl()->removeCustom('shop'), 'DELETE', $base.'/apps/shop/ssl/custom', null],
            'ssl dns list' => [fn (Cipi $c) => $c->ssl()->dnsAccounts(), 'GET', $base.'/ssl/dns', null],
            'ssl dns set' => [fn (Cipi $c) => $c->ssl()->setDnsAccount('cf-token-value-xxxxxxxx', 'prod'), 'PUT', $base.'/ssl/dns', '{"name":"prod","token":"cf-token-value-xxxxxxxx"}'],
            'ssl dns remove' => [fn (Cipi $c) => $c->ssl()->removeDnsAccount('prod'), 'DELETE', $base.'/ssl/dns/prod', null],
            'ssl trusted' => [fn (Cipi $c) => $c->ssl()->trusted(), 'GET', $base.'/ssl/trust', null],
            'ssl trust' => [fn (Cipi $c) => $c->ssl()->trust("-----BEGIN CERTIFICATE-----\nCA\n-----END CERTIFICATE-----\n", 'acme-root'), 'POST', $base.'/ssl/trust', '{"certificate":"-----BEGIN CERTIFICATE-----\nCA\n-----END CERTIFICATE-----\n","name":"acme-root"}'],
            'ssl trust, the name from the certificate' => [fn (Cipi $c) => $c->ssl()->trust('-----BEGIN CERTIFICATE-----'), 'POST', $base.'/ssl/trust', '{"certificate":"-----BEGIN CERTIFICATE-----"}'],
            'ssl untrust' => [fn (Cipi $c) => $c->ssl()->untrust('acme-root'), 'DELETE', $base.'/ssl/trust/acme-root', null],
            'ssl acme' => [fn (Cipi $c) => $c->ssl()->acme(), 'GET', $base.'/ssl/acme', null],
            'ssl acme set' => [fn (Cipi $c) => $c->ssl()->setAcme('https://ca.internal:9000/acme/acme/directory'), 'PUT', $base.'/ssl/acme', '{"server":"https://ca.internal:9000/acme/acme/directory"}'],
            'ssl acme set with eab' => [fn (Cipi $c) => $c->ssl()->setAcme('https://ca.internal/directory', 'kid-1', 'hmac-key'), 'PUT', $base.'/ssl/acme', '{"server":"https://ca.internal/directory","eab_kid":"kid-1","eab_hmac":"hmac-key"}'],
            'ssl acme remove' => [fn (Cipi $c) => $c->ssl()->removeAcme(), 'DELETE', $base.'/ssl/acme', null],
            'packages' => [fn (Cipi $c) => $c->packages()->list(), 'GET', $base.'/packages', null],
            'packages install' => [fn (Cipi $c) => $c->packages()->install('browsershot'), 'POST', $base.'/packages/browsershot', null],
            'packages remove' => [fn (Cipi $c) => $c->packages()->remove('fonts-cjk'), 'DELETE', $base.'/packages/fonts-cjk', null],
            'nginx show' => [fn (Cipi $c) => $c->nginx()->show('shop'), 'GET', $base.'/apps/shop/nginx', null],
            'nginx update' => [fn (Cipi $c) => $c->nginx()->update('shop', "expires 7d;\n"), 'PUT', $base.'/apps/shop/nginx', '{"config":"expires 7d;\n"}'],
            'nginx reset' => [fn (Cipi $c) => $c->nginx()->reset('shop'), 'DELETE', $base.'/apps/shop/nginx', null],
            'nginx wildcards' => [fn (Cipi $c) => $c->nginx()->wildcards(), 'GET', $base.'/nginx/wildcards', null],
            'nginx wildcards sync' => [fn (Cipi $c) => $c->nginx()->syncWildcards(), 'POST', $base.'/nginx/wildcards/sync', null],
            'apps create laravel-go' => [fn (Cipi $c) => $c->apps()->create(['user' => 'gopher', 'domain' => 'gopher.test', 'repository' => 'git@github.com:acme/gopher.git', 'framework' => 'laravel-go', 'ssr' => true, 'go_main' => './cmd/server']), 'POST', $base.'/apps', '{"user":"gopher","domain":"gopher.test","repository":"git@github.com:acme/gopher.git","framework":"laravel-go","ssr":true,"go_main":"./cmd/server"}'],
            'apps update laravel-go main' => [fn (Cipi $c) => $c->apps()->update('gopher', ['go_main' => '.', 'queue' => false]), 'PUT', $base.'/apps/gopher', '{"go_main":".","queue":false}'],
            'go status' => [fn (Cipi $c) => $c->go()->status(), 'GET', $base.'/go', null],
            'go install' => [fn (Cipi $c) => $c->go()->install(), 'POST', $base.'/go/install', null],
            'go update' => [fn (Cipi $c) => $c->go()->update(), 'POST', $base.'/go/update', null],
            'go clean' => [fn (Cipi $c) => $c->go()->clean('gopher'), 'POST', $base.'/apps/gopher/go/clean', null],
            'logs of a laravel-go app' => [fn (Cipi $c) => $c->logs()->get('gopher', 'go'), 'GET', $base.'/apps/gopher/logs?type=go', null],
            'rust status' => [fn (Cipi $c) => $c->rust()->status(), 'GET', $base.'/rust', null],
            'rust install' => [fn (Cipi $c) => $c->rust()->install(), 'POST', $base.'/rust/install', null],
            'rust update' => [fn (Cipi $c) => $c->rust()->update(), 'POST', $base.'/rust/update', null],
            'rust prune' => [fn (Cipi $c) => $c->rust()->prune(), 'POST', $base.'/rust/prune', null],
            'rust clean' => [fn (Cipi $c) => $c->rust()->clean('fast'), 'POST', $base.'/apps/fast/rust/clean', null],
            'create symfony with workers' => [fn (Cipi $c) => $c->apps()->create(['user' => 'api', 'domain' => 'api.example.com', 'repository' => 'git@github.com:acme/api.git', 'framework' => 'symfony', 'worker' => 'async', 'scheduler' => true]), 'POST', $base.'/apps', '{"user":"api","domain":"api.example.com","repository":"git@github.com:acme/api.git","framework":"symfony","worker":"async","scheduler":true}'],
            'update rust ssr' => [fn (Cipi $c) => $c->apps()->update('fast', ['ssr' => true]), 'PUT', $base.'/apps/fast', '{"ssr":true}'],
            'cache list' => [fn (Cipi $c) => $c->cache()->list(), 'GET', $base.'/cache', null],
            'cache show' => [fn (Cipi $c) => $c->cache()->show('shop'), 'GET', $base.'/apps/shop/cache', null],
            'cache enable' => [fn (Cipi $c) => $c->cache()->enable('shop'), 'PUT', $base.'/apps/shop/cache', '{"enabled":true}'],
            'cache enable with settings' => [fn (Cipi $c) => $c->cache()->enable('shop', '1h', '2g', false), 'PUT', $base.'/apps/shop/cache', '{"enabled":true,"ttl":"1h","size":"2g","clear_on_deploy":false}'],
            'cache enable with paths left out' => [fn (Cipi $c) => $c->cache()->enable('shop', ttl: '1h', exclude: ['/cart*', '/feed']), 'PUT', $base.'/apps/shop/cache', '{"enabled":true,"ttl":"1h","exclude":["/cart*","/feed"]}'],
            'cache enable with no path of its own' => [fn (Cipi $c) => $c->cache()->enable('shop', exclude: []), 'PUT', $base.'/apps/shop/cache', '{"enabled":true,"exclude":[]}'],
            'cache exclude' => [fn (Cipi $c) => $c->cache()->exclude('shop', ['/cart*', '/checkout*']), 'PUT', $base.'/apps/shop/cache/exclude', '{"exclude":["/cart*","/checkout*"]}'],
            'cache exclude none' => [fn (Cipi $c) => $c->cache()->exclude('shop', []), 'PUT', $base.'/apps/shop/cache/exclude', '{"exclude":[]}'],
            'cache cookies' => [fn (Cipi $c) => $c->cache()->cookies('shop', ['wmc_current_currency', 'pll_*']), 'PUT', $base.'/apps/shop/cache/cookies', '{"cookies":["wmc_current_currency","pll_*"]}'],
            'cache cookies none' => [fn (Cipi $c) => $c->cache()->cookies('shop', []), 'PUT', $base.'/apps/shop/cache/cookies', '{"cookies":[]}'],
            'cache exclude from a keyed array' => [fn (Cipi $c) => $c->cache()->exclude('shop', ['a' => '/cart*', 'b' => '/feed']), 'PUT', $base.'/apps/shop/cache/exclude', '{"exclude":["/cart*","/feed"]}'],
            'cache disable' => [fn (Cipi $c) => $c->cache()->disable('shop'), 'PUT', $base.'/apps/shop/cache', '{"enabled":false}'],
            'cache enable in memory' => [fn (Cipi $c) => $c->cache()->enable('shop', storage: 'memory'), 'PUT', $base.'/apps/shop/cache', '{"enabled":true,"storage":"memory"}'],
            'cache enable on disk with a size' => [fn (Cipi $c) => $c->cache()->enable('shop', size: '512m', storage: 'disk'), 'PUT', $base.'/apps/shop/cache', '{"enabled":true,"size":"512m","storage":"disk"}'],
            'object cache show' => [fn (Cipi $c) => $c->objectCache()->show('blog'), 'GET', $base.'/apps/blog/cache/object', null],
            'object cache enable' => [fn (Cipi $c) => $c->objectCache()->enable('blog'), 'PUT', $base.'/apps/blog/cache/object', '{"enabled":true}'],
            'object cache enable with memory' => [fn (Cipi $c) => $c->objectCache()->enable('blog', '256mb'), 'PUT', $base.'/apps/blog/cache/object', '{"enabled":true,"memory":"256mb"}'],
            'object cache disable' => [fn (Cipi $c) => $c->objectCache()->disable('blog'), 'PUT', $base.'/apps/blog/cache/object', '{"enabled":false}'],
            'object cache flush' => [fn (Cipi $c) => $c->objectCache()->flush('blog'), 'POST', $base.'/apps/blog/cache/object/flush', null],
            'cache clear' => [fn (Cipi $c) => $c->cache()->clear('shop'), 'POST', $base.'/apps/shop/cache/clear', null],
            'cache purge' => [fn (Cipi $c) => $c->cache()->purge('shop', ['/blog/hello/', '/blog/*', 'https://www.shop.test/x/']), 'POST', $base.'/apps/shop/cache/purge', '{"paths":["/blog/hello/","/blog/*","https://www.shop.test/x/"]}'],
            'cache purge one page' => [fn (Cipi $c) => $c->cache()->purge('shop', '/'), 'POST', $base.'/apps/shop/cache/purge', '{"paths":["/"]}'],
            'octane show' => [fn (Cipi $c) => $c->octane()->show('shop'), 'GET', $base.'/apps/shop/octane', null],
            'octane php' => [fn (Cipi $c) => $c->octane()->php('shop', '8.5'), 'PUT', $base.'/apps/shop/octane/php', '{"php":"8.5"}'],
            'octane restart' => [fn (Cipi $c) => $c->octane()->restart('shop'), 'POST', $base.'/apps/shop/octane/restart', null],
            'octane builds' => [fn (Cipi $c) => $c->octane()->builds(), 'GET', $base.'/frankenphp', null],
            'octane upgrade one' => [fn (Cipi $c) => $c->octane()->upgrade('shop'), 'POST', $base.'/frankenphp/upgrade', '{"app":"shop"}'],
            'octane upgrade all' => [fn (Cipi $c) => $c->octane()->upgrade(), 'POST', $base.'/frankenphp/upgrade', null],
            'protocols status' => [fn (Cipi $c) => $c->protocols()->status(), 'GET', $base.'/firewall', null],
            'protocols http2 on' => [fn (Cipi $c) => $c->protocols()->enableHttp2(), 'PUT', $base.'/firewall/http2', null],
            'protocols http2 off' => [fn (Cipi $c) => $c->protocols()->disableHttp2(), 'DELETE', $base.'/firewall/http2', null],
            'protocols http3 on' => [fn (Cipi $c) => $c->protocols()->enableHttp3(), 'PUT', $base.'/firewall/http3', null],
            'protocols http3 off' => [fn (Cipi $c) => $c->protocols()->disableHttp3(), 'DELETE', $base.'/firewall/http3', null],
            'valkey list' => [fn (Cipi $c) => $c->valkey()->list(), 'GET', $base.'/valkey', null],
            'valkey isolate' => [fn (Cipi $c) => $c->valkey()->isolate('shop'), 'POST', $base.'/valkey/isolate', '{"app":"shop"}'],
            'valkey isolate empty' => [fn (Cipi $c) => $c->valkey()->isolate('shop', false), 'POST', $base.'/valkey/isolate', '{"app":"shop","copy":false}'],
            'valkey isolate all' => [fn (Cipi $c) => $c->valkey()->isolateAll(), 'POST', $base.'/valkey/isolate', '{"all":true}'],
            'valkey share' => [fn (Cipi $c) => $c->valkey()->share('shop'), 'POST', $base.'/valkey/share', '{"app":"shop"}'],
            'valkey restart' => [fn (Cipi $c) => $c->valkey()->restart('shop'), 'POST', $base.'/valkey/shop/restart', null],
            'valkey flush shared' => [fn (Cipi $c) => $c->valkey()->flushShared(), 'POST', $base.'/valkey/flush-shared', null],
            'monitor' => [fn (Cipi $c) => $c->monitor()->list(), 'GET', $base.'/monitor', null],
            'metrics overview' => [fn (Cipi $c) => $c->metrics()->overview(), 'GET', $base.'/metrics', null],
            'metrics host series' => [fn (Cipi $c) => $c->metrics()->series(metrics: ['cpu', 'mem'], range: '7d'), 'GET', $base.'/metrics/series?metrics=cpu%2Cmem&range=7d', null],
            'metrics app series' => [fn (Cipi $c) => $c->metrics()->series('shop', 'http_5xx', from: 1795000000, to: 1795086400), 'GET', $base.'/apps/shop/metrics?metrics=http_5xx&from=1795000000&to=1795086400', null],
            'metrics uptime' => [fn (Cipi $c) => $c->metrics()->uptime('shop', '30d'), 'GET', $base.'/metrics/uptime?app=shop&range=30d', null],
            'metrics events' => [fn (Cipi $c) => $c->metrics()->events(source: 'deploy', limit: 20), 'GET', $base.'/metrics/events?source=deploy&limit=20', null],
            'metrics settings' => [fn (Cipi $c) => $c->metrics()->settings(), 'GET', $base.'/metrics/settings', null],
            'metrics retention' => [fn (Cipi $c) => $c->metrics()->retention(rawDays: 3, rollupDays: 60), 'PUT', $base.'/metrics/settings', '{"raw_days":3,"rollup_days":60}'],
            'metrics probe off' => [fn (Cipi $c) => $c->metrics()->updateSettings(['probe' => false]), 'PUT', $base.'/metrics/settings', '{"probe":false}'],
            'metrics heartbeat' => [fn (Cipi $c) => $c->metrics()->setHeartbeat('https://hc-ping.com/x', 5), 'PUT', $base.'/metrics/heartbeat', '{"url":"https://hc-ping.com/x","every":5}'],
            'metrics heartbeat off' => [fn (Cipi $c) => $c->metrics()->removeHeartbeat(), 'DELETE', $base.'/metrics/heartbeat', null],
            'metrics heartbeat test' => [fn (Cipi $c) => $c->metrics()->testHeartbeat(), 'POST', $base.'/metrics/heartbeat/test', null],
            'notifications' => [fn (Cipi $c) => $c->notifications()->get(), 'GET', $base.'/notifications', null],
            'notification add slack' => [fn (Cipi $c) => $c->notifications()->add('slack', 'ops', ['url' => 'https://hooks.slack.com/services/x', 'test' => true]), 'POST', $base.'/notifications/channels', '{"type":"slack","id":"ops","url":"https://hooks.slack.com/services/x","test":true}'],
            'notification add smtp' => [fn (Cipi $c) => $c->notifications()->add('smtp', 'ignored', ['host' => 'smtp.test']), 'POST', $base.'/notifications/channels', '{"type":"smtp","host":"smtp.test"}'],
            'notification update' => [fn (Cipi $c) => $c->notifications()->update('oncall', ['chat_id' => '-2']), 'PUT', $base.'/notifications/channels/oncall', '{"chat_id":"-2"}'],
            'notification remove' => [fn (Cipi $c) => $c->notifications()->remove('ops'), 'DELETE', $base.'/notifications/channels/ops', null],
            'notification enable' => [fn (Cipi $c) => $c->notifications()->enable('ops'), 'POST', $base.'/notifications/channels/ops/enable', null],
            'notification disable' => [fn (Cipi $c) => $c->notifications()->disable('ops'), 'POST', $base.'/notifications/channels/ops/disable', null],
            'notification test all' => [fn (Cipi $c) => $c->notifications()->test(), 'POST', $base.'/notifications/channels/all/test', null],
            'notification triggers' => [fn (Cipi $c) => $c->notifications()->triggers(), 'GET', $base.'/notifications/triggers', null],
            'notification set triggers' => [fn (Cipi $c) => $c->notifications()->setTriggers(['deploy_success' => false]), 'PUT', $base.'/notifications/triggers', '{"triggers":{"deploy_success":false}}'],
            'notification all off but' => [fn (Cipi $c) => $c->notifications()->setAllTriggers(false, ['deploy_fail']), 'PUT', $base.'/notifications/triggers', '{"all":false,"on":["deploy_fail"]}'],
            'notification reset triggers' => [fn (Cipi $c) => $c->notifications()->resetTriggers(), 'POST', $base.'/notifications/triggers/reset', null],
            'notification settings' => [fn (Cipi $c) => $c->notifications()->settings(), 'GET', $base.'/notifications/settings', null],
            'notification timezone' => [fn (Cipi $c) => $c->notifications()->setTimezone('Europe/Rome'), 'PUT', $base.'/notifications/settings', '{"timezone":"Europe/Rome"}'],
            'notification timezone of the server' => [fn (Cipi $c) => $c->notifications()->setTimezone(null), 'PUT', $base.'/notifications/settings', '{"timezone":null}'],
            'notification server name' => [fn (Cipi $c) => $c->notifications()->setServerName('production'), 'PUT', $base.'/notifications/settings', '{"server_name":"production"}'],
            'basicauth agent' => [fn (Cipi $c) => $c->basicAuth()->agent('shop'), 'GET', $base.'/apps/shop/basicauth/agent', null],
            'basicauth agent set' => [fn (Cipi $c) => $c->basicAuth()->setAgent('shop', 'protected'), 'PUT', $base.'/apps/shop/basicauth/agent', '{"mode":"protected"}'],
            'disk usage' => [fn (Cipi $c) => $c->disk()->usage(), 'GET', $base.'/disk', null],
            'disk databases' => [fn (Cipi $c) => $c->disk()->databases(), 'GET', $base.'/disk/dbs', null],
            'zero trust' => [fn (Cipi $c) => $c->zeroTrust()->status(), 'GET', $base.'/zt', null],
            'zero trust mesh' => [fn (Cipi $c) => $c->zeroTrust()->mesh(), 'GET', $base.'/zt', null],
            'zero trust status for a browser' => [fn (Cipi $c) => $c->zeroTrust()->status('198.51.100.7'), 'GET', $base.'/zt?client=198.51.100.7', null],
            'mesh join tailscale' => [fn (Cipi $c) => $c->zeroTrust()->joinMesh('tailscale', 'tskey-auth-k1', ['hostname' => 'web1', 'tags' => ['cipi'], 'direct' => true]), 'POST', $base.'/zt/mesh', '{"provider":"tailscale","key":"tskey-auth-k1","hostname":"web1","tags":["cipi"],"direct":true}'],
            'mesh join netbird self-hosted' => [fn (Cipi $c) => $c->zeroTrust()->joinMesh('netbird', 'A1B2C3D4-E5F6', ['control_url' => 'https://nb.example.com']), 'POST', $base.'/zt/mesh', '{"provider":"netbird","key":"A1B2C3D4-E5F6","control_url":"https://nb.example.com"}'],
            'mesh adopt a connected client' => [fn (Cipi $c) => $c->zeroTrust()->joinMesh('tailscale'), 'POST', $base.'/zt/mesh', '{"provider":"tailscale"}'],
            'mesh leave' => [fn (Cipi $c) => $c->zeroTrust()->leaveMesh(), 'DELETE', $base.'/zt/mesh', null],
            'mesh lock ssh' => [fn (Cipi $c) => $c->zeroTrust()->lockMesh('ssh'), 'POST', $base.'/zt/mesh/lock', '{"port":"ssh"}'],
            'mesh lock http for a browser' => [fn (Cipi $c) => $c->zeroTrust()->lockMesh('http', '198.51.100.7'), 'POST', $base.'/zt/mesh/lock', '{"port":"http","client":"198.51.100.7"}'],
            'mesh unlock http' => [fn (Cipi $c) => $c->zeroTrust()->unlockMesh('http'), 'DELETE', $base.'/zt/mesh/lock', '{"port":"http"}'],
            'tailscale ssh on' => [fn (Cipi $c) => $c->zeroTrust()->tailscaleSsh(true), 'PUT', $base.'/zt/mesh/ssh', '{"enabled":true}'],
            'tailscale ssh off' => [fn (Cipi $c) => $c->zeroTrust()->tailscaleSsh(false), 'PUT', $base.'/zt/mesh/ssh', '{"enabled":false}'],
            'sync key' => [fn (Cipi $c) => $c->sync()->key(), 'GET', $base.'/sync/key', null],
            'sync check' => [fn (Cipi $c) => $c->sync()->check('203.0.113.9'), 'POST', $base.'/sync/check', '{"host":"203.0.113.9","port":22}'],
            'sync check on a port' => [fn (Cipi $c) => $c->sync()->check('fra2.tail1234.ts.net', 2222), 'POST', $base.'/sync/check', '{"host":"fra2.tail1234.ts.net","port":2222}'],
            'sync trust' => [fn (Cipi $c) => $c->sync()->trust('ssh-ed25519 AAAAC3Nz cipi@prod'), 'POST', $base.'/sync/trust', '{"key":"ssh-ed25519 AAAAC3Nz cipi@prod"}'],
            'sync untrust' => [fn (Cipi $c) => $c->sync()->untrust('ssh-ed25519 AAAAC3Nz cipi@prod'), 'DELETE', $base.'/sync/trust', '{"key":"ssh-ed25519 AAAAC3Nz cipi@prod"}'],
            'sync push every app' => [fn (Cipi $c) => $c->sync()->push('203.0.113.9'), 'POST', $base.'/sync/push', '{"host":"203.0.113.9","port":22,"apps":[],"with_db":false,"with_storage":false}'],
            'sync push chosen apps with data' => [fn (Cipi $c) => $c->sync()->push('10.0.0.12', [3 => 'shop', 7 => 'blog'], true, true, 2222), 'POST', $base.'/sync/push', '{"host":"10.0.0.12","port":2222,"apps":["shop","blog"],"with_db":true,"with_storage":true}'],
            'deploy status' => [fn (Cipi $c) => $c->deploys()->status('shop'), 'GET', $base.'/apps/shop/deploy/status', null],
            'deploy status tail' => [fn (Cipi $c) => $c->deploys()->status('shop', 50), 'GET', $base.'/apps/shop/deploy/status?tail=50', null],
            'deploy history' => [fn (Cipi $c) => $c->deploys()->history('shop'), 'GET', $base.'/apps/shop/deploy/history', null],
            'deploy history limit' => [fn (Cipi $c) => $c->deploys()->history('shop', 10), 'GET', $base.'/apps/shop/deploy/history?limit=10', null],
            'deploys last' => [fn (Cipi $c) => $c->deploys()->last(), 'GET', $base.'/deploys/last', null],
            'node install' => [fn (Cipi $c) => $c->node()->install(24), 'POST', $base.'/node/install', '{"major":"24"}'],
            'node upgrade all' => [fn (Cipi $c) => $c->node()->upgrade(), 'POST', $base.'/node/upgrade', null],
            'node upgrade one' => [fn (Cipi $c) => $c->node()->upgrade(22, restart: true), 'POST', $base.'/node/upgrade', '{"major":"22","restart":true}'],
            'node upgrade restart' => [fn (Cipi $c) => $c->node()->upgrade(restart: true), 'POST', $base.'/node/upgrade', '{"restart":true}'],
            'node default' => [fn (Cipi $c) => $c->node()->setDefault('system'), 'PUT', $base.'/node/default', '{"major":"system"}'],
            'node remove' => [fn (Cipi $c) => $c->node()->remove(20), 'DELETE', $base.'/node/20', null],
            'db create for app' => [fn (Cipi $c) => $c->databases()->create('shop_reports', app: 'shop'), 'POST', $base.'/dbs', '{"name":"shop_reports","app":"shop"}'],
            'db link' => [fn (Cipi $c) => $c->databases()->link('shop_reports', 'shop'), 'POST', $base.'/dbs/shop_reports/link', '{"app":"shop"}'],
            'db link engine' => [fn (Cipi $c) => $c->databases()->link('shop_reports', 'shop', 'pgsql'), 'POST', $base.'/dbs/shop_reports/link', '{"app":"shop","engine":"pgsql"}'],
            'db unlink' => [fn (Cipi $c) => $c->databases()->unlink('shop_reports'), 'DELETE', $base.'/dbs/shop_reports/link', null],
            'db unlink engine' => [fn (Cipi $c) => $c->databases()->unlink('shop_reports', 'pgsql'), 'DELETE', $base.'/dbs/shop_reports/link', '{"engine":"pgsql"}'],
            'db restore file' => [fn (Cipi $c) => $c->databases()->restore('shop', '/var/log/cipi/backups/shop.sql.gz'), 'POST', $base.'/dbs/shop/restore', '{"file":"/var/log/cipi/backups/shop.sql.gz"}'],
            'db restore upload' => [fn (Cipi $c) => $c->databases()->restoreUpload('shop', '0b9d6c1e-58f3-4a52-9c0e-3f6a5a1d2e44', 'pgsql'), 'POST', $base.'/dbs/shop/restore', '{"upload_id":"0b9d6c1e-58f3-4a52-9c0e-3f6a5a1d2e44","engine":"pgsql"}'],
            'db upload limits' => [fn (Cipi $c) => $c->databases()->uploadLimits(), 'GET', $base.'/dbs/uploads/limits', null],
            'db upload start' => [fn (Cipi $c) => $c->databases()->startUpload('shop.sql.gz', 1234), 'POST', $base.'/dbs/uploads', '{"filename":"shop.sql.gz","size":1234}'],
            'db upload cancel' => [fn (Cipi $c) => $c->databases()->cancelUpload('0b9d6c1e-58f3-4a52-9c0e-3f6a5a1d2e44'), 'DELETE', $base.'/dbs/uploads/0b9d6c1e-58f3-4a52-9c0e-3f6a5a1d2e44', null],
            'backups status' => [fn (Cipi $c) => $c->backups()->status(), 'GET', $base.'/backups', null],
            'backups runs' => [fn (Cipi $c) => $c->backups()->runs(), 'GET', $base.'/backups/runs', null],
            'backups runs profile' => [fn (Cipi $c) => $c->backups()->runs('nightly'), 'GET', $base.'/backups/runs?profile=nightly', null],
            'backups run all' => [fn (Cipi $c) => $c->backups()->run(), 'POST', $base.'/backups/run', null],
            'backups run profile' => [fn (Cipi $c) => $c->backups()->run('nightly'), 'POST', $base.'/backups/run', '{"profile":"nightly"}'],
            'backups verify' => [fn (Cipi $c) => $c->backups()->verify('nightly'), 'POST', $base.'/backups/verify', '{"profile":"nightly"}'],
            'backups test all' => [fn (Cipi $c) => $c->backups()->testDestinations(), 'POST', $base.'/backups/destinations/test', null],
            'backups test one' => [fn (Cipi $c) => $c->backups()->testDestinations('offsite'), 'POST', $base.'/backups/destinations/test', '{"name":"offsite"}'],
            'backups add sftp' => [fn (Cipi $c) => $c->backups()->addSftpDestination('box', 'u1.your-storagebox.de', 'u1', 23, 'cipi'), 'POST', $base.'/backups/destinations', '{"type":"sftp","name":"box","host":"u1.your-storagebox.de","user":"u1","port":23,"path":"cipi"}'],
            'backups edit sftp' => [fn (Cipi $c) => $c->backups()->updateSftpDestination('box', ['new_key' => true]), 'PUT', $base.'/backups/destinations/box', '{"new_key":true}'],
            'backups sftp key' => [fn (Cipi $c) => $c->backups()->destinationKey('box'), 'GET', $base.'/backups/destinations/box/key', null],
            'backups remove destination' => [fn (Cipi $c) => $c->backups()->removeDestination('box'), 'DELETE', $base.'/backups/destinations/box', null],
            'backups add s3' => [fn (Cipi $c) => $c->backups()->addS3Destination('offsite', 'acme-offsite', 'AKIAX', 'sEcR3t', 'auto', 'https://abc.r2.cloudflarestorage.com'), 'POST', $base.'/backups/destinations', '{"type":"s3","name":"offsite","bucket":"acme-offsite","key":"AKIAX","secret":"sEcR3t","region":"auto","endpoint":"https://abc.r2.cloudflarestorage.com"}'],
            'backups add s3 aws' => [fn (Cipi $c) => $c->backups()->addS3Destination('offsite', 'acme-offsite', 'AKIAX', 'sEcR3t'), 'POST', $base.'/backups/destinations', '{"type":"s3","name":"offsite","bucket":"acme-offsite","key":"AKIAX","secret":"sEcR3t","region":"eu-central-1"}'],
            'backups edit s3' => [fn (Cipi $c) => $c->backups()->updateS3Destination('offsite', ['region' => 'us-east-1', 'endpoint' => 'none']), 'PUT', $base.'/backups/destinations/offsite', '{"region":"us-east-1","endpoint":"none"}'],
            'backups configure' => [fn (Cipi $c) => $c->backups()->configure(), 'PUT', $base.'/backups/config', null],
            'backups add s3 named s3, profiles' => [fn (Cipi $c) => $c->backups()->addS3Destination('s3', 'acme-backups', 'AKIAX', 'sEcR3t', profiles: ['default']), 'POST', $base.'/backups/destinations', '{"type":"s3","name":"s3","bucket":"acme-backups","key":"AKIAX","secret":"sEcR3t","region":"eu-central-1","profiles":["default"]}'],
            'backups add sftp, profiles' => [fn (Cipi $c) => $c->backups()->addSftpDestination('sftp', 'u1.your-storagebox.de', 'u1', 23, 'cipi', ['default']), 'POST', $base.'/backups/destinations', '{"type":"sftp","name":"sftp","host":"u1.your-storagebox.de","user":"u1","port":23,"path":"cipi","profiles":["default"]}'],
            'backups edit, profiles' => [fn (Cipi $c) => $c->backups()->updateS3Destination('s3', ['profiles' => ['default', 'hourly-db']]), 'PUT', $base.'/backups/destinations/s3', '{"profiles":["default","hourly-db"]}'],
            'backups key' => [fn (Cipi $c) => $c->backups()->encryptionKey(), 'GET', $base.'/backups/key', null],
            'backups key rotate' => [fn (Cipi $c) => $c->backups()->rotateKey(), 'POST', $base.'/backups/key/rotate', null],
            'backups prune' => [fn (Cipi $c) => $c->backups()->prune(), 'POST', $base.'/backups/prune', null],
            'backups prune dry run' => [fn (Cipi $c) => $c->backups()->prune('nightly', true), 'POST', $base.'/backups/prune', '{"profile":"nightly","dry_run":true}'],
            'update policy' => [fn (Cipi $c) => $c->updates()->policy(), 'GET', $base.'/self-update/policy', null],
            'update policy set' => [fn (Cipi $c) => $c->updates()->setPolicy(true, 12, 'SHA256:abc'), 'PUT', $base.'/self-update/policy', '{"verify":true,"delay_hours":12,"fingerprint":"SHA256:abc"}'],
            'update policy delay only' => [fn (Cipi $c) => $c->updates()->setPolicy(delayHours: 0), 'PUT', $base.'/self-update/policy', '{"delay_hours":0}'],
            'backups profile create' => [fn (Cipi $c) => $c->backups()->createProfile('nightly', ['destinations' => ['local', 's3'], 'scope' => 'db', 'every' => '1d', 'keep' => 7, 'keep_days' => 0, 'keep_weeks' => 4, 'encrypt' => true]), 'POST', $base.'/backups/profiles', '{"name":"nightly","destinations":["local","s3"],"scope":"db","every":"1d","keep":7,"keep_days":0,"keep_weeks":4,"encrypt":true}'],
            'backups profile update' => [fn (Cipi $c) => $c->backups()->updateProfile('nightly', ['cron' => '0 3 * * *', 'exclude_tables' => []]), 'PUT', $base.'/backups/profiles/nightly', '{"cron":"0 3 * * *","exclude_tables":[]}'],
            'backups profile exclude paths' => [fn (Cipi $c) => $c->backups()->updateProfile('nightly', ['exclude_paths' => ['storage/app/uploads', 'shop:*.mp4']]), 'PUT', $base.'/backups/profiles/nightly', '{"exclude_paths":["storage/app/uploads","shop:*.mp4"]}'],
            'backups profile buckets' => [fn (Cipi $c) => $c->backups()->createProfile('media', ['destinations' => ['offsite'], 'scope' => 'storage', 'buckets' => ['media', 'docs-*']]), 'POST', $base.'/backups/profiles', '{"name":"media","destinations":["offsite"],"scope":"storage","buckets":["media","docs-*"]}'],
            'backups profile delete' => [fn (Cipi $c) => $c->backups()->deleteProfile('nightly'), 'DELETE', $base.'/backups/profiles/nightly', null],
            'backups profile enable' => [fn (Cipi $c) => $c->backups()->enableProfile('nightly'), 'POST', $base.'/backups/profiles/nightly/enable', null],
            'backups profile disable' => [fn (Cipi $c) => $c->backups()->disableProfile('nightly'), 'POST', $base.'/backups/profiles/nightly/disable', null],
            'deploy key' => [fn (Cipi $c) => $c->apps()->deployKey('shop'), 'GET', $base.'/apps/shop/deploy-key', null],
            'deploy key regenerate' => [fn (Cipi $c) => $c->apps()->regenerateDeployKey('shop'), 'POST', $base.'/apps/shop/deploy-key/regenerate', '{"manual":false}'],
            'deploy key regenerate, by hand' => [fn (Cipi $c) => $c->apps()->regenerateDeployKey('shop', manual: true), 'POST', $base.'/apps/shop/deploy-key/regenerate', '{"manual":true}'],
            'deploy' => [fn (Cipi $c) => $c->deploys()->start('shop'), 'POST', $base.'/apps/shop/deploy', null],
            'deploy, verbose' => [fn (Cipi $c) => $c->deploys()->start('shop', verbose: 3), 'POST', $base.'/apps/shop/deploy', '{"verbose":3}'],
            'deploy, verbose 0' => [fn (Cipi $c) => $c->deploys()->start('shop', 0), 'POST', $base.'/apps/shop/deploy', '{"verbose":0}'],
            'rollback' => [fn (Cipi $c) => $c->deploys()->rollback('shop'), 'POST', $base.'/apps/shop/deploy/rollback', null],
            'rollback, verbose' => [fn (Cipi $c) => $c->deploys()->rollback('shop', verbose: 1), 'POST', $base.'/apps/shop/deploy/rollback', '{"verbose":1}'],
            'db engines' => [fn (Cipi $c) => $c->databases()->engines(), 'GET', $base.'/dbs/engines', null],
            'db uninstall plan' => [fn (Cipi $c) => $c->databases()->uninstallPlan('mariadb'), 'GET', $base.'/dbs/engines/mariadb/uninstall', null],
            'db uninstall, remove' => [fn (Cipi $c) => $c->databases()->uninstallEngine('mysql', 'remove'), 'POST', $base.'/dbs/engines/mysql/uninstall', '{"action":"remove"}'],
            'db uninstall, remove, forced, no dump' => [fn (Cipi $c) => $c->databases()->uninstallEngine('pgsql', action: 'remove', force: true, noDump: true), 'POST', $base.'/dbs/engines/pgsql/uninstall', '{"action":"remove","force":true,"no_dump":true}'],
            'db uninstall, switch' => [fn (Cipi $c) => $c->databases()->uninstallEngine('mariadb', action: 'switch'), 'POST', $base.'/dbs/engines/mariadb/uninstall', '{"action":"switch"}'],
            'raw request' => [fn (Cipi $c) => $c->request('GET', '/apps/shop'), 'GET', $base.'/apps/shop', null],
        ];
    }

    private function assertError(int $status, string $class): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = [
            'status' => $status,
            'body' => '{"error":"nope"}',
            'headers' => [],
        ];

        try {
            $this->client($transport)->server()->status();
            $this->fail('Expected '.$class);
        } catch (\Throwable $exception) {
            $this->assertInstanceOf($class, $exception);
            $this->assertSame($status, $exception->getCode());
        }
    }

    /**
     * @param  (callable(float): void)|null  $sleeper
     */
    public function test_an_app_is_cloned_as_a_job_and_its_status_is_read(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 202, 'body' => '{"job_id":"9b1c","status":"pending"}', 'headers' => []];
        $transport->queue[] = [
            'status' => 200,
            'body' => '{"data":{"app":"shop","kind":"laravel","scheduler":{"enabled":true,"state":"late","last_run":"2026-12-06T10:00:00Z","last_exit":0,"age_seconds":900},"processes":[{"name":"shop-horizon","role":"horizon","state":"FATAL"}],"databases":[{"name":"shop","engine":"mariadb","bytes":1048576,"tables":12}],"valkey":null,"checks":[{"level":"crit","check":"horizon","message":"Horizon is on and not running"}],"summary":{"crit":1,"warn":1}}}',
            'headers' => [],
        ];
        $cipi = $this->client($transport);

        $job = $cipi->apps()->clone('blog', ['domain' => 'demo.blog.test', 'env' => 'staging', 'with_db' => false]);
        $status = $cipi->apps()->status('shop')['data'];

        $this->assertSame('9b1c', $job['job_id']);
        $this->assertSame('POST', $transport->calls[0]['method']);
        $this->assertSame('https://panel.test/api/apps/blog/clone', $transport->calls[0]['url']);
        $this->assertSame(['domain' => 'demo.blog.test', 'env' => 'staging', 'with_db' => false], json_decode((string) $transport->calls[0]['body'], true));
        $this->assertSame('GET', $transport->calls[1]['method']);
        $this->assertSame('https://panel.test/api/apps/shop/status', $transport->calls[1]['url']);
        $this->assertSame('late', $status['scheduler']['state']);
        $this->assertSame('horizon', $status['checks'][0]['check']);
    }

    public function test_shared_directories_and_the_switch_go_with_create_and_update(): void
    {
        $transport = new FakeTransport;
        $transport->queue[] = ['status' => 202, 'body' => '{"job_id":"a1","status":"pending"}', 'headers' => []];
        $transport->queue[] = ['status' => 202, 'body' => '{"job_id":"a2","status":"pending"}', 'headers' => []];
        $cipi = $this->client($transport);

        $cipi->apps()->create(['user' => 'fast', 'domain' => 'fast.test', 'repository' => 'git@github.com:acme/fast.git',
            'framework' => 'laravel-rust', 'shared_dirs' => ['public/uploads'], 'switch' => 'recreate']);
        $cipi->apps()->update('shop', ['shared_dirs' => []]);

        $this->assertSame(['public/uploads'], json_decode((string) $transport->calls[0]['body'], true)['shared_dirs']);
        $this->assertSame('recreate', json_decode((string) $transport->calls[0]['body'], true)['switch']);
        $this->assertSame('PUT', $transport->calls[1]['method']);
        $this->assertSame(['shared_dirs' => []], json_decode((string) $transport->calls[1]['body'], true));
    }

    private function client(FakeTransport $transport, ?callable $sleeper = null): Cipi
    {
        return Cipi::connect('https://panel.test', 'secret-token', [
            'transport' => $transport,
            'sleeper' => $sleeper ?? static function (): void {},
        ]);
    }
}
