<?php

/*
 * Copyright (c) 2025-2026 Netresearch DTT GmbH
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

declare(strict_types=1);

return [
    'ctrl' => [
        'title'          => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model',
        'label'          => 'name',
        'label_alt'      => 'identifier,model_id',
        'tstamp'         => 'tstamp',
        'crdate'         => 'crdate',
        'sortby'         => 'sorting',
        'default_sortby' => 'name ASC',
        'delete'         => 'deleted',
        'enablecolumns'  => [
            'disabled' => 'hidden',
        ],
        'typeicon_classes' => ['default' => 'nrllm-record-model'],
        'rootLevel'        => -1,
        'security'         => [
            'ignorePageTypeRestriction' => true,
        ],
    ],
    'types' => [
        '0' => [
            'showitem' => '
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
                    --palette--;;identity,
                    provider_uid,
                    model_id,
                --div--;LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tab.capabilities,
                    capabilities,
                    --palette--;;capability_provenance,
                    --palette--;;reasoning_profile,
                    --palette--;;reasoning_provenance,
                    --palette--;;sampling_provenance,
                    --palette--;;limits,
                --div--;LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tab.pricing,
                    --palette--;;pricing,
                --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
                    hidden,
                    --palette--;;status
            ',
        ],
    ],
    'palettes' => [
        'identity' => [
            'label'    => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.identity',
            'showitem' => 'identifier, name, --linebreak--, description',
        ],
        'capability_provenance' => [
            'label'    => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.capability_provenance',
            'showitem' => 'capabilities_discovered, --linebreak--, capabilities_source, capabilities_confirmed_at',
        ],
        'reasoning_profile' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.reasoning_profile',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.reasoning_profile.description',
            'showitem'    => 'reasoning_override, tool_route_override, --linebreak--, reasoning_efforts_override',
        ],
        'reasoning_provenance' => [
            'label'    => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.reasoning_provenance',
            'showitem' => 'reasoning_discovered, reasoning_efforts_discovered, --linebreak--, reasoning_source, reasoning_confirmed_at',
        ],
        'sampling_provenance' => [
            'label'    => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.sampling_provenance',
            'showitem' => 'sampling_measured, sampling_api_version, sampling_measured_at',
        ],
        'limits' => [
            'label'    => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.model_limits',
            'showitem' => 'context_length, max_output_tokens, dimensions, --linebreak--, default_timeout',
        ],
        'pricing' => [
            'label'    => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.pricing',
            'showitem' => 'cost_input, cost_output',
        ],
        'status' => [
            'label'    => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:palette.status',
            'showitem' => 'is_active, is_default',
        ],
    ],
    'columns' => [
        'hidden' => [
            'label'  => 'LLL:EXT:core/Resources/Private/Language/locallang_general.xlf:LGL.hidden',
            'config' => [
                'type'    => 'check',
                'default' => 0,
            ],
        ],
        'identifier' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.identifier',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.identifier.description',
            'config'      => [
                'type'     => 'input',
                'size'     => 30,
                'max'      => 100,
                'trim'     => true,
                'eval'     => 'alphanum_x,lower,unique',
                'required' => true,
            ],
        ],
        'name' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.name',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.name.description',
            'config'      => [
                'type'     => 'input',
                'size'     => 50,
                'max'      => 255,
                'trim'     => true,
                'required' => true,
            ],
        ],
        'description' => [
            'label'  => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.description',
            'config' => [
                'type' => 'text',
                'cols' => 40,
                'rows' => 3,
                'trim' => true,
            ],
        ],
        'provider_uid' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.provider_uid',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.provider_uid.description',
            'config'      => [
                'type'          => 'select',
                'renderType'    => 'selectSingle',
                'foreign_table' => 'tx_nrllm_provider',
                // The chosen option's description under the select, and the controls
                // the user may use (ADR-255).
                'fieldControl' => [
                    'listModule' => ['renderType' => 'nrllmManageRecords', 'disabled' => false, 'options' => ['module' => 'nrllm_providers', 'title' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:choiceHelp.manage.providers']],
                ],
                'fieldWizard' => [
                    'nrllmChoiceHelp' => ['renderType' => 'nrllmChoiceHelp'],
                ],
                'foreign_table_where' => 'AND {#tx_nrllm_provider}.{#hidden} = 0 AND {#tx_nrllm_provider}.{#deleted} = 0 ORDER BY tx_nrllm_provider.priority DESC, tx_nrllm_provider.name',
                'items'               => [
                    ['label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.provider_uid.select', 'value' => 0],
                ],
                'default'  => 0,
                'required' => true,
                'minitems' => 1,
            ],
        ],
        'model_id' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.model_id',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.model_id.description',
            'config'      => [
                'type'        => 'user',
                'renderType'  => 'modelIdWithFetch',
                'max'         => 150,
                'placeholder' => 'e.g., gpt-5.2, claude-sonnet-4-6, gemini-3-pro-preview',
                'required'    => true,
            ],
        ],
        'context_length' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.context_length',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.context_length.description',
            'config'      => [
                'type'  => 'number',
                'size'  => 15,
                'range' => [
                    'lower' => 0,
                ],
                'default' => 0,
            ],
        ],
        'max_output_tokens' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.max_output_tokens',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.max_output_tokens.description',
            'config'      => [
                'type'  => 'number',
                'size'  => 15,
                'range' => [
                    'lower' => 0,
                ],
                'default' => 0,
            ],
        ],
        'dimensions' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.dimensions',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.dimensions.description',
            'config'      => [
                'type'  => 'number',
                'size'  => 15,
                'range' => [
                    'lower' => 0,
                ],
                'default' => 0,
            ],
        ],
        'default_timeout' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.default_timeout',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.default_timeout.description',
            'config'      => [
                'type'  => 'number',
                'size'  => 5,
                'range' => [
                    'lower' => 0,
                    'upper' => 600,
                ],
                'default' => 120,
            ],
        ],
        'capabilities' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.description',
            'config'      => [
                'type'       => 'select',
                'renderType' => 'selectCheckBox',
                'items'      => [
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.chat',
                        'value' => 'chat',
                        'icon'  => 'content-message',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.completion',
                        'value' => 'completion',
                        'icon'  => 'actions-document-new',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.embeddings',
                        'value' => 'embeddings',
                        'icon'  => 'actions-database',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.vision',
                        'value' => 'vision',
                        'icon'  => 'actions-image',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.streaming',
                        'value' => 'streaming',
                        'icon'  => 'actions-play',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.tools',
                        'value' => 'tools',
                        'icon'  => 'actions-cog',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.json_mode',
                        'value' => 'json_mode',
                        'icon'  => 'mimetypes-text-js',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.audio',
                        'value' => 'audio',
                        'icon'  => 'mimetypes-media-audio',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.image',
                        'value' => 'image',
                        'icon'  => 'actions-image',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.text_to_speech',
                        'value' => 'text_to_speech',
                        'icon'  => 'actions-music',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.transcription',
                        'value' => 'transcription',
                        'icon'  => 'actions-file-audio',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities.decision',
                        'value' => 'decision',
                        'icon'  => 'actions-check-square',
                    ],
                ],
                'default' => 'chat',
            ],
        ],
        // Capability provenance (ADR-160). Written by
        // `Service\Model\CapabilityVerifier`, never by hand — read-only here so
        // the record editor shows where the declaration above came from without
        // offering to forge it. The fields must exist in TCA regardless of the
        // form: since TYPO3 v14 Extbase builds its column maps from the TCA
        // schema, so a column absent here is silently not persisted.
        'capabilities_discovered' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities_discovered',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities_discovered.description',
            'config'      => [
                'type'       => 'input',
                'size'       => 40,
                'readOnly'   => true,
                'searchable' => false,
            ],
        ],
        'capabilities_confirmed_at' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities_confirmed_at',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities_confirmed_at.description',
            'config'      => [
                'type'     => 'number',
                'readOnly' => true,
            ],
        ],
        'capabilities_source' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities_source',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.capabilities_source.description',
            'config'      => [
                'type'       => 'input',
                'size'       => 20,
                'readOnly'   => true,
                'searchable' => false,
            ],
        ],
        // Reasoning profile (ADR-275). The three operator fields win over the
        // bundled table, the discovered profile and the family default; empty
        // defers to them.
        'reasoning_override' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_override',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_override.description',
            'config'      => [
                'type'       => 'select',
                'renderType' => 'selectSingle',
                'items'      => [
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_override.auto',
                        'value' => '',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_override.yes',
                        'value' => 'yes',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_override.no',
                        'value' => 'no',
                    ],
                ],
                'default' => '',
            ],
        ],
        'reasoning_efforts_override' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override.description',
            'config'      => [
                'type'       => 'select',
                'renderType' => 'selectCheckBox',
                'items'      => [
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override.none',
                        'value' => 'none',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override.minimal',
                        'value' => 'minimal',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override.low',
                        'value' => 'low',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override.medium',
                        'value' => 'medium',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override.high',
                        'value' => 'high',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override.xhigh',
                        'value' => 'xhigh',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_override.max',
                        'value' => 'max',
                    ],
                ],
                'default' => '',
            ],
        ],
        'tool_route_override' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.tool_route_override',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.tool_route_override.description',
            'config'      => [
                'type'       => 'select',
                'renderType' => 'selectSingle',
                'items'      => [
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.tool_route_override.auto',
                        'value' => '',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.tool_route_override.chat_completions',
                        'value' => 'chat_completions',
                    ],
                    [
                        'label' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.tool_route_override.responses',
                        'value' => 'responses',
                    ],
                ],
                'default' => '',
            ],
        ],
        // Discovered reasoning profile (ADR-275). Written by
        // `Service\Model\CapabilityVerifier` only, read-only here like the
        // capability provenance above. Empty means "not measured".
        'reasoning_discovered' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_discovered',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_discovered.description',
            'config'      => [
                'type'       => 'input',
                'size'       => 5,
                'readOnly'   => true,
                'searchable' => false,
            ],
        ],
        'reasoning_efforts_discovered' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_discovered',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_efforts_discovered.description',
            'config'      => [
                'type'       => 'input',
                'size'       => 30,
                'readOnly'   => true,
                'searchable' => false,
            ],
        ],
        'reasoning_source' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_source',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_source.description',
            'config'      => [
                'type'       => 'input',
                'size'       => 20,
                'readOnly'   => true,
                'searchable' => false,
            ],
        ],
        'reasoning_confirmed_at' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_confirmed_at',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.reasoning_confirmed_at.description',
            'config'      => [
                'type'     => 'number',
                'readOnly' => true,
            ],
        ],
        // Sampling measurement (ADR-330). Written by
        // `Provider\Claude\ClaudeSamplingProbe` only, read-only here like the
        // reasoning provenance above. Empty means "not measured".
        'sampling_measured' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.sampling_measured',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.sampling_measured.description',
            'config'      => [
                'type'       => 'input',
                'size'       => 5,
                'readOnly'   => true,
                'searchable' => false,
            ],
        ],
        'sampling_api_version' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.sampling_api_version',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.sampling_api_version.description',
            'config'      => [
                'type'       => 'input',
                'size'       => 12,
                'readOnly'   => true,
                'searchable' => false,
            ],
        ],
        'sampling_measured_at' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.sampling_measured_at',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.sampling_measured_at.description',
            'config'      => [
                'type'     => 'number',
                'readOnly' => true,
            ],
        ],
        'cost_input' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.cost_input',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.cost_input.description',
            'config'      => [
                'type' => 'number',
                // A decimal (ADR-211): 4.2 cents per million tokens is a price.
                'format' => 'decimal',
                'size'   => 10,
                'range'  => [
                    'lower' => 0,
                ],
                'default' => 0,
            ],
        ],
        'cost_output' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.cost_output',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.cost_output.description',
            'config'      => [
                'type' => 'number',
                // A decimal (ADR-211): 4.2 cents per million tokens is a price.
                'format' => 'decimal',
                'size'   => 10,
                'range'  => [
                    'lower' => 0,
                ],
                'default' => 0,
            ],
        ],
        'is_active' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.is_active',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.is_active.description',
            'config'      => [
                'type'    => 'check',
                'default' => 1,
            ],
        ],
        'is_default' => [
            'label'       => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.is_default',
            'description' => 'LLL:EXT:nr_llm/Resources/Private/Language/locallang_tca.xlf:tx_nrllm_model.is_default.description',
            'config'      => [
                'type'    => 'check',
                'default' => 0,
            ],
        ],
    ],
];
