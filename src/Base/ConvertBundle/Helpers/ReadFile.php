<?php
/**
 * Created by PhpStorm.
 * User: Deividas
 * Date: 14.3.12
 * Time: 10.34
 */

namespace Base\ConvertBundle\Helpers;

use Base\UserBundle\Entity\User;
use Damis\DatasetsBundle\Entity\Dataset;
use ReflectionClass;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\Response;

class ReadFile
{
    /**
     * ARFF attribute name for a column header of an uploaded table; a column without a header (often an
     * exported row number) gets attribute_<column index>, because an empty name breaks the ARFF file.
     */
    public static function attributeName($header, $key): string
    {
        $name = preg_replace('/[^\w\d_]/', '_', trim((string) $header));

        return $name === '' ? 'attribute_' . $key : $name;
    }

    /**
     * Delimiter of an uploaded csv/txt table: the first of comma, semicolon, tab and space that splits the first
     * 20 records into the same number (> 1) of columns. Quoted text ("a, b c", also over several lines) is one
     * value. Without such a delimiter: the one found most often in the first line.
     */
    public static function detectDelimiter(string $path): string
    {
        $delimiters = [',', ';', "\t", ' '];
        foreach ($delimiters as $delimiter) {
            $counts = [];
            $handle = fopen($path, 'r');
            while ($handle && count($counts) < 20 && ($record = fgetcsv($handle, null, $delimiter, '"', '\\')) !== false) {
                if ($record !== [null]) { // blank line
                    $counts[] = count($delimiter === ' ' ? array_filter($record, fn ($cell) => trim((string) $cell) !== '') : $record);
                }
            }
            if ($handle) {
                fclose($handle);
            }
            $counts = array_unique($counts);
            if (count($counts) === 1 && reset($counts) > 1) {
                return $delimiter;
            }
        }
        $handle = fopen($path, 'r');
        $first = $handle ? (string) fgets($handle) : '';
        if ($handle) {
            fclose($handle);
        }
        $found = array_map(fn ($delimiter) => substr_count($first, $delimiter), $delimiters);

        return $delimiters[array_search(max($found), $found, true)];
    }

    /**
     * One @data line: values with a delimiter, quote or space are quoted ("" inside), as getRows() reads them back.
     * An ARFF instance is one line, so line breaks inside a value become spaces.
     */
    public static function arffDataLine(array $row): string
    {
        return implode(',', array_map(function ($value) {
            // ASCII classes only: \s and \R would also match bytes of UTF-8 letters (ą is C4 85)
            $value = preg_replace('/[ \t]*[\r\n]+[ \t]*/', ' ', (string) $value);

            return preg_match('/[ \t,"\'%{}]/', $value) ? '"' . str_replace('"', '""', $value) . '"' : $value;
        }, array_values($row)));
    }

    /** Name of an "@attribute <name> <type>" line, in its original case. */
    public static function attributeLineName(string $line): string
    {
        return preg_split('/\s+/', trim($line), 3)[1] ?? '';
    }

    /**
     * Reads file and returns rows
     *
     * @param String $path
     * @param String $format
     * @return array
     */
    function getRows($path, $format)
    {
        $row = 0;
        $rows = [];
        $memoryLimit = ini_get('memory_limit');
        $suffix = '';
        sscanf($memoryLimit, '%u%c', $number, $suffix);
        if (isset($suffix)) {
            $number = $number * 1024 ** strpos(' KMG', (string) $suffix);
        }
        if (memory_get_usage(true) + filesize($path) * 5.8 > $number) {
            return false;
        }
        if ($format == 'tab') {
            $delimiter = "\t";
        } elseif ($format == 'arff')
            $delimiter = ",";
        else {
            $delimiter = self::detectDelimiter($path);
        }

        if (($handle = fopen($path, "r")) !== false) {
            while (($data = fgetcsv($handle, null, $delimiter, '"', '\\')) !== false) {
                if (memory_get_usage(true) > $number - 1000000) {
                    return false;
                }

                $num = count($data);
                $row++;
                if ($row === 1) {
                    // UTF-8 byte order mark of files saved by Excel ("CSV UTF-8")
                    $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]);
                }
                for ($c = 0; $c < $num; $c++) {
                    // String should be not empty. If string is '0', empty function return true
                    $trimmed = trim((string) $data[$c]);
                    // Skip empty cells for space delimiter (multiple consecutive spaces = one delimiter)
                    if ($delimiter === ' ' && $trimmed === '') {
                        continue;
                    }
                    $rows[$row][] = $trimmed;
                }
            }
            fclose($handle);
        }
        return $rows;
    }

    /**
     * Returns files attributes
     *
     * @param String  $path
     * @param boolean $withType True - returning associative array with type and attribute name
     * @return array
     */
    function getAttributes($path, $withType = false)
    {
        $rows = $this->getRows($path, 'arff');
        $attributes = [];
        foreach ($rows as $row) {
            if (str_starts_with(strtolower((string) $row[key($row)]), '@attribute')) {
                $str = preg_replace('/\s+/i', " ", (string) $row[key($row)]);
                $attr = explode(' ', (string) $str);
                if (!$withType) {
                    $attributes[] = $attr[1];
                } else {
                    $attributes[] = ['type' => strtolower($attr[2]), 'name' => $attr[1]];
                }
            }
        }

        return $attributes;
    }

    /**
     * Returns file attributes with class attribute
     *
     * @param String $path
      * @return array
     */
    function getClassAttr($path)
    {
        $rows = $this->getRows($path, 'arff');
        $attributes = [];
        foreach ($rows as $row) {
            if (str_starts_with(strtolower((string) $row[key($row)]), '@attribute class')) {
                $str = preg_replace('/\s+/i', " ", (string) $row[key($row)]);
                $attr = explode(' ', (string) $str);
                $attributes[] = $attr[1].'_attr';
            } elseif (str_starts_with(strtolower((string) $row[key($row)]), '@attribute')) {
                $str = preg_replace('/\s+/i', " ", (string) $row[key($row)]);
                $attr = explode(' ', (string) $str);
                $attributes[] = $attr[1];
            }
        }
        return $attributes;
    }

    /**
     * Function will calculate a posible range for rows file
     * @param type $rows
     * @param type $classNr
     * @return array
     */
    public function getClassRange($rows, $classNr)
    {
        $range = [];
        foreach ($rows as $row) {
            if (str_starts_with(strtolower((string) $row[0]), '@attribute') ||
                str_starts_with(strtolower((string) $row[0]), '@data') ||
                str_starts_with(strtolower((string) $row[0]), '@relation') ||
                $row[0] == '%') {
                continue;
            } else {
                $range[] = $row[$classNr];
            }
        }
        return array_unique($range, SORT_REGULAR);
    }

    /**
     * Select dataset features. Used in select features component
     *
     * @param $datasetId
     * @param $attr
     * @param $class
     * @param $userId
     * @param $container
     * @return int
     */
    public function selectFeatures($datasetId, $attr, $class, $userId, $container)
    {
        $em = $container->get('doctrine')->getManager();
        $dataset = $em->getRepository(Dataset::class)->findOneByDatasetId($datasetId);
        $projectDir = $container->getParameter('kernel.project_dir');
        $rows = @$this->getRows($projectDir . '/public' . $dataset->getFilePath(), 'arff');
        $nr = 0;
        $file = '';

        if (!in_array($class, $attr) && $class != "") {
            $attrs = $attr;
            $attrs[] = $class;
        } else {
            $attrs = $attr;
        }

        foreach ($rows as $row) {
            if (str_starts_with(strtolower((string) $row[0]), '@attribute')) {
                if ($nr == $class && $class != "") {
                    if (str_starts_with(strtolower((string) $row[0]), '@attribute class')) {
                        // Set class atributes
                        $classAttributes = preg_replace('/.*\{(.*)\}.*/i', "{\\1}", implode(', ', $row));
                        $file .= '@attribute class '.$classAttributes;
                    } else {
                        // We get all posible values of attribute
                        $file .= '@attribute class {'.implode(',', $this->getClassRange(@$rows, $class)).'}';
                    }
                    $file .= PHP_EOL;
                } elseif (in_array($nr, $attr)) {
                    foreach ($row as $value) {
                        $file .= $value;
                    }
                    $file .= PHP_EOL;
                }
                $nr++;
            } elseif (str_starts_with(strtolower((string) $row[0]), '@data') ||
                        str_starts_with(strtolower((string) $row[0]), '@relation')) {
                foreach ($row as $value) {
                    $file .= $value;
                }
                $file .= PHP_EOL;
             // Ignore comments
            } elseif ($row[0] == '%') {
                continue;
            } else {
                $rowData = [];
                foreach ($attrs as $at) {
                    // Check if the index exists in the row
                    if (isset($row[$at])) {
                        $rowData[] = $row[$at];
                    }
                }
                // Only write the row if we have data
                if (!empty($rowData)) {
                    $file .= implode(',', $rowData) . PHP_EOL;
                }
            }
        }
        $temp_folder = $container->getParameter("kernel.cache_dir");
        $temp_file = $temp_folder.'/'.basename($dataset->getDatasetTitle().time().'.arff');

        $filew = fopen($temp_file, "w");
        fwrite($filew, $file);
        fclose($filew);

        $file = new File($temp_file);
        $user = $em->getRepository(User::class)->findOneById($userId);
        $file_entity = new Dataset();
        $file_entity->setUser($user);
        $file_entity->setDatasetTitle('experiment result');
        $file_entity->setDatasetCreated(time());
        $file_entity->setDatasetIsMidas(false);
        $file_entity->setHidden(true);
        $em->persist($file_entity);
        $em->flush();

        // Manual file save replacement
        $projectDir = $container->getParameter('kernel.project_dir');
        $targetDir = $projectDir . '/public/uploads/datasets';
        
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        $originalName = $file->getFilename();
        $newName = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9\._-]/', '', $originalName);
        
        $file->move($targetDir, $newName);
        
        $relativePath = '/uploads/datasets/' . $newName;
        $file_entity->setFilePath($relativePath);
        $file_entity->setFile(['path' => $relativePath]);

        $em->flush();

        // $ref_class = new ReflectionClass(Dataset::class);
        // $mapping = $container->get('iphp.filestore.mapping.factory')->getMappingFromField($file_entity, $ref_class, 'file');
        // $file_data = $container->get('iphp.filestore.filestorage.file_system')->upload($mapping, $file);
        // $file_entity->setFile($file_data);
        // $file_entity->setFilePath($file_data['path']);
        // $em->flush();

        // $file->move() already moved the file, so original temp file is gone.
        // @unlink($temp_file);

        return $file_entity->getDatasetId();

    }
}

