<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Uploaded tables whose first header cell was empty (e.g. an exported row number column) were converted to ARFF
 * with an attribute that has no name ("@ATTRIBUTE  INTEGER"), so the XLS/XLSX/CSV downloads and experiments read
 * the columns wrongly. Upload conversion now names such a column attribute_<index>; this gives the same name to
 * the attributes of files already converted. Only header lines with a type and no name are changed.
 */
final class Version20261209130000 extends AbstractMigration
{
    private const NAMELESS = '/^(@attribute)[ \t]+(integer|real|numeric|string)[ \t]*$/i';

    public function getDescription(): string
    {
        return 'Datasets: name ARFF attributes converted without a name';
    }

    public function up(Schema $schema): void
    {
        $public = dirname(__DIR__).'/public';
        $paths = $this->connection->fetchFirstColumn("SELECT DISTINCT DatasetFilePath FROM dataset WHERE DatasetFilePath LIKE '%.arff'");
        foreach ($paths as $path) {
            $file = $public.$path;
            if (is_file($file) && self::fix($file)) {
                $this->write('named the attributes of '.$path);
            }
        }
    }

    /** Rewrites the header of $file when it has a nameless attribute; the data part is copied unchanged. */
    public static function fix(string $file): bool
    {
        $in = fopen($file, 'r');
        if (!$in) {
            return false;
        }
        $header = '';
        $index = 0;
        $changed = false;
        while (($line = fgets($in)) !== false) {
            $trimmed = rtrim($line, "\r\n");
            if (preg_match(self::NAMELESS, $trimmed, $m)) {
                $line = $m[1].' attribute_'.$index.' '.$m[2].substr($line, strlen($trimmed));
                $changed = true;
            }
            if (stripos(ltrim($trimmed), '@attribute') === 0) {
                ++$index;
            }
            $header .= $line;
            if (stripos(ltrim($trimmed), '@data') === 0) {
                break;
            }
        }
        if (!$changed) {
            fclose($in);

            return false;
        }

        // copy back over the original, so it keeps its owner and permissions
        $temp = $file.'.fix';
        $out = fopen($temp, 'w');
        fwrite($out, $header);
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        $ok = copy($temp, $file);
        unlink($temp);

        return $ok;
    }

    public function down(Schema $schema): void
    {
        // the nameless attributes were invalid ARFF; nothing to restore
    }
}
