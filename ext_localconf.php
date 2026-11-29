<?php

declare(strict_types=1);

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['RTE']['Presets']['provenance'] = 'EXT:provenance_facts/Configuration/RTE/Provenance.yaml';

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['provenance-facts']
    = \CmsProvenance\ProvenanceFacts\Hook\RefuseTakenFactId::class;
