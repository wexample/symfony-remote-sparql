<?php

namespace Wexample\SymfonyRemoteSparql\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Wexample\SymfonyRemote\Helper\ClientOptionsConfigHelper;

class Configuration implements ConfigurationInterface
{
    public const string WIKIDATA_URL = 'https://query.wikidata.org/sparql';

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('wexample_symfony_remote_sparql');

        $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('user_agent')
                    ->defaultValue('wexample-symfony-remote-sparql/1.0')
                    ->info('Who asks: public endpoints turn away anonymous clients. Name the app.')
                ->end()
                ->arrayNode('endpoints')
                    ->info('The endpoints, by name; Wikidata\'s query service when none is given.')
                    ->useAttributeAsKey('name')
                    ->defaultValue(['wikidata' => [
                        'url' => self::WIKIDATA_URL,
                        'label' => 'Wikidata Query Service',
                        'entity_prefix' => 'http://www.wikidata.org/entity/',
                        // Whole: a default is taken as written, without the node's own defaults.
                        'options' => ['timeout' => 120.0, 'connect_timeout' => 0.0, 'retries' => 2, 'retry_delay' => 10.0, 'rate_limit_delay' => 0.0],
                    ]])
                    ->arrayPrototype()
                        ->children()
                            ->scalarNode('url')->isRequired()->cannotBeEmpty()->end()
                            ->scalarNode('label')->defaultNull()->end()
                            ->scalarNode('entity_prefix')->defaultNull()->info('The URI prefix cut from entity values: `http://www.wikidata.org/entity/` gives `Q42`.')->end()
                        ->end()
                        ->append(ClientOptionsConfigHelper::createNode(timeout: 120, retries: 2, retryDelay: 10))
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
