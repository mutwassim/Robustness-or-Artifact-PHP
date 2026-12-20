<?php
declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

/** Repository layout the API, CI and paper depend on (ported from test_structure.py). */
final class StructureTest extends TestCase
{
    public function testSourceFilesExist(): void
    {
        $root = Support::root();
        foreach (['backend/public/index.php', 'backend/src/Api.php', 'backend/src/Model.php',
                     'ml/url_utils.py', 'ml/attacks.py', 'ml/export_model.py', 'ml/models/model_bundle.joblib',
                     'ml/models/host_only_bundle.joblib', 'frontend/package.json', 'README.md'] as $file) {
            $this->assertFileExists("$root/$file");
        }
    }

    public function testResearchArtifactsExist(): void
    {
        $root = Support::root();
        foreach (['01_audit', '02_clean', '03_attacks', '04_etld1'] as $name) {
            $this->assertFileExists("$root/results/$name.json");
        }
        $this->assertFileExists("$root/frontend/public/results.json");
    }
}
