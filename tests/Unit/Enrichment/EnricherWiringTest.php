<?php

namespace App\Tests\Unit\Enrichment;

use App\Enrichment\AnthropicEnricher;
use App\Enrichment\ProductEnricherInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpClient\HttpClient;

// Reads config/services.yaml as prod and dev do, without services_test.yaml.
// EnricherBindingTest covers the test env override.
class EnricherWiringTest extends TestCase
{
    public function testProdAndDevUseAnthropicEnricher(): void
    {
        $container = $this->loadServices();

        $this->assertSame(AnthropicEnricher::class, (string) $container->getAlias(ProductEnricherInterface::class));
        // all(), because getParameter() returns a placeholder for env() entries.
        $parameters = $container->getParameterBag()->all();
        $this->assertSame('', $parameters['env(ANTHROPIC_API_KEY)']);
        $this->assertSame('claude-haiku-5-5', $parameters['env(ENRICHMENT_MODEL)']);
    }

    public function testHttpClientCannotRetry(): void
    {
        $container = $this->loadServices();

        $argument = $container->getDefinition(AnthropicEnricher::class)->getArgument('$httpClient');
        $this->assertSame('app.anthropic.http_client', (string) $argument);

        // A plain HttpClient::create(): no RetryableHttpClient, no framework options.
        $client = $container->getDefinition('app.anthropic.http_client');
        $this->assertSame([HttpClient::class, 'create'], $client->getFactory());
        $this->assertSame([], $client->getArguments());
        foreach ($container->getDefinitions() as $definition) {
            $this->assertNotSame('app.anthropic.http_client', $definition->getDecoratedService()[0] ?? null);
        }
    }

    private function loadServices(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 3).'/config'), 'prod'))->load('services.yaml');

        return $container;
    }
}
