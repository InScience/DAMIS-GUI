<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Experiment examples on damis.midas.lt whose input file is missing.
 *
 * Uploads made before 2026-01-15 were not copied to the current server, so the examples "RDF" and
 * "Norm_stub_duom_analize" (dataset 12 "stuburas") and "exampleAlgorithm" (dataset 6 "arff_test") failed with
 * "File download ... HTTP error 404". Their author uploaded both files again on 2026-01-16 (datasets 56 and 57);
 * the examples now use those. A replacement is made only when the old file is missing and the new one exists, so
 * the migration does nothing on other databases.
 *
 * The file box of "Norm_stub_duom_analize" also lacked the parameter id, so its input dataset was not recognised
 * as an example input (DatasetVoter); it gets the id of the file component's output parameter.
 */
final class Version20261209120000 extends AbstractMigration
{
    /** old dataset id => [old file, new dataset id, new file] */
    private const REPLACEMENTS = [
        6 => ['/uploads/datasets/694d56ca46c68_arff_test.arff', 57, '/uploads/datasets/696988bcbb2c6_arff_test.arff'],
        12 => ['/uploads/datasets/694f16feb5600_stuburas.arff', 56, '/uploads/datasets/69698898522bf_stuburas.arff'],
    ];

    public function getDescription(): string
    {
        return 'Experiment examples: replace input datasets whose files are missing';
    }

    public function up(Schema $schema): void
    {
        $public = dirname(__DIR__).'/public';
        $paths = $this->connection->fetchAllKeyValue('SELECT DatasetID, DatasetFilePath FROM dataset');
        $map = [];
        foreach (self::REPLACEMENTS as $old => [$oldPath, $new, $newPath]) {
            if (($paths[$old] ?? null) === $oldPath && ($paths[$new] ?? null) === $newPath
                && !is_file($public.$oldPath) && is_file($public.$newPath)) {
                $map[$old] = $new;
            }
        }
        if (!$map) {
            return;
        }

        // the "Choose uploaded file" component and its output parameter (the chosen dataset id)
        $row = $this->connection->fetchAssociative(
            "SELECT c.ComponentID, p.ParameterID FROM component c JOIN parameter p ON p.ComponentID = c.ComponentID
             WHERE c.ComponentWSDLCallFunction = 'EXISTING FILE' AND p.ParameterConnectionTypeID = 2"
        );
        if (!$row) {
            return;
        }
        $fileComponent = (string) $row['ComponentID'];
        $fileParameter = (string) $row['ParameterID'];

        $examples = $this->connection->fetchAllKeyValue(
            "SELECT e.ExperimentID, e.ExperimentGUIData FROM experiment e
             JOIN experimentstatus s ON s.ExperimentStatusID = e.ExperimentStatusID WHERE s.ExperimentStatus = 'EXAMPLE'"
        );
        foreach ($examples as $id => $guiData) {
            // GUI data: boxes JSON *** connections JSON
            $parts = explode('***', (string) $guiData, 2);
            $boxes = json_decode($parts[0], true);
            if (!is_array($boxes)) {
                continue;
            }
            $changed = false;
            foreach ($boxes as &$box) {
                if ((string) ($box['componentId'] ?? '') !== $fileComponent) {
                    continue;
                }
                foreach ($box['form_parameters'] as &$parameter) {
                    if (isset($map[(int) ($parameter['value'] ?? 0)])) {
                        $parameter = ['id' => $fileParameter, 'value' => (string) $map[(int) $parameter['value']]];
                        $changed = true;
                    }
                }
                unset($parameter);
            }
            unset($box);
            if ($changed) {
                $parts[0] = json_encode($boxes, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $this->addSql('UPDATE experiment SET ExperimentGUIData = ? WHERE ExperimentID = ?', [implode('***', $parts), $id]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        // the old files no longer exist: going back would break the examples again
    }
}
