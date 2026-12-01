<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Netresearch\NrLlm\Tests\Functional\Controller\Backend;

use Netresearch\NrLlm\Domain\Model\Model;
use Netresearch\NrLlm\Domain\Model\Provider;
use Netresearch\NrLlm\Provider\Claude\ClaudeSamplingResolver;
use Netresearch\NrLlm\Provider\ClaudeProvider;
use Netresearch\NrLlm\Provider\OpenAi\ModelRecordProfileResolver;
use Netresearch\NrLlm\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request as ExtbaseRequest;

/**
 * Whether a Claude model is sent `temperature`, and which source decided it,
 * in the model list (ADR-330, spec 066 R8).
 *
 * Rendered from the same map the controller assigns
 * (`ClaudeSamplingResolver::resolveForList()`), so a mistyped Fluid property
 * or a missing label key fails here instead of in the module.
 */
#[CoversNothing]
final class ModelListSamplingCellRenderTest extends AbstractFunctionalTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function anUnmeasuredNewClaudeModelIsSentNoTemperatureByTheTable(): void
    {
        $body = $this->render([$this->model(1, 'anthropic', 'claude-sonnet-5-5')]);

        self::assertStringContainsString('data-nrllm-sampling="table"', $body);
        self::assertStringContainsString('Sends no temperature', $body);
        self::assertStringContainsString('(table in code)', $body);
    }

    #[Test]
    public function aMeasuredGatewayNameIsSentTemperatureByItsMeasurement(): void
    {
        $model = $this->model(2, 'anthropic', 'my-claude-sonnet-4-5');
        $model->_setProperty('samplingMeasured', 'yes');
        $model->_setProperty('samplingApiVersion', ClaudeProvider::API_VERSION);
        $model->_setProperty('samplingMeasuredAt', 1764403200);

        $body = $this->render([$model]);

        self::assertStringContainsString('data-nrllm-sampling="probe"', $body);
        self::assertStringContainsString('Sends temperature', $body);
        self::assertStringContainsString('(measured)', $body);
    }

    #[Test]
    public function aModelOfAnotherAdapterShowsNoSamplingLine(): void
    {
        $body = $this->render([$this->model(3, 'openai', 'gpt-6-astra')]);

        self::assertStringNotContainsString('data-nrllm-sampling', $body);
    }

    private function model(int $uid, string $adapterType, string $modelId): Model
    {
        $provider = new Provider();
        $provider->_setProperty('uid', $uid);
        $provider->setName('Provider ' . $uid);
        $provider->setAdapterType($adapterType);

        $model = new Model();
        $model->_setProperty('uid', $uid);
        $model->setName('Model ' . $uid);
        $model->setIdentifier('model-' . $uid);
        $model->setModelId($modelId);
        $model->setCapabilities('chat');
        $model->setProvider($provider);

        return $model;
    }

    private function extbaseRequest(): ExtbaseRequest
    {
        $parameters = new ExtbaseRequestParameters();
        $parameters->setControllerName('Backend\\Model');
        $parameters->setControllerActionName('list');
        $parameters->setControllerExtensionName('NrLlm');

        $serverRequest = (new ServerRequest('https://typo3-testing.local/typo3/', 'GET'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('extbase', $parameters);
        $serverRequest = $serverRequest->withAttribute('normalizedParams', NormalizedParams::createFromRequest($serverRequest));

        $GLOBALS['TYPO3_REQUEST'] = $serverRequest;

        return new ExtbaseRequest($serverRequest);
    }

    /**
     * @param list<Model> $models
     */
    private function render(array $models): string
    {
        $view = $this->getService(ViewFactoryInterface::class)->create(new ViewFactoryData(
            templateRootPaths: ['EXT:nr_llm/Resources/Private/Templates/'],
            partialRootPaths: ['EXT:nr_llm/Resources/Private/Partials/'],
            layoutRootPaths: [
                'EXT:nr_llm/Resources/Private/Layouts/',
                'EXT:backend/Resources/Private/Layouts/',
            ],
            templatePathAndFilename: GeneralUtility::getFileAbsFileName(
                'EXT:nr_llm/Resources/Private/Templates/Backend/Model/List.html',
            ),
            request: $this->extbaseRequest(),
        ));

        $editUrls = [];
        foreach ($models as $model) {
            $editUrls[(int) $model->getUid()] = '/typo3/record/edit';
        }

        $view->assignMultiple([
            'models'           => $models,
            'providers'        => [],
            'capabilities'     => Model::getAllCapabilities(),
            'editUrls'         => $editUrls,
            'newUrl'           => '/typo3/record/edit',
            'wizardUrl'        => '/typo3/module/nrllm/wizard',
            'hasDefaultModel'  => true,
            'costByModel'      => [],
            'reqByModel'       => [],
            'tokByModel'       => [],
            'reasoningByModel' => ModelRecordProfileResolver::resolveForList($models),
            'samplingByModel'  => ClaudeSamplingResolver::resolveForList($models),
        ]);

        return $view->render();
    }
}
