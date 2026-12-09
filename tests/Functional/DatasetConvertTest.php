<?php

namespace App\Tests\Functional;

use Damis\DatasetsBundle\Entity\Dataset;
use DoctrineMigrations\Version20261209130000;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** An uploaded table whose first column has no header (an exported row number) converts to ARFF and to Excel. */
class DatasetConvertTest extends DamisWebTestCase
{
    /**
     * like the reviewed file (an Excel "CSV UTF-8" export): byte order mark, semicolons, unnamed index column, text
     * with spaces, commas, quotes and line breaks
     */
    private const CSV = "\xEF\xBB\xBF;heading;content;is_propaganda\r\n"
        ."0;Plain heading;\"First line.\nSecond line, with a comma.\";1\r\n"
        ."1;\"Heading, with a comma and \"\"quotes\"\"\";Ąžuolas ir gydymą;0\r\n"
        ."2;Another heading with many many words in it;\"\nStarts with a line break\";1\r\n";

    private const ROWS = [
        ['attribute_0', 'heading', 'content', 'is_propaganda'],
        [0, 'Plain heading', 'First line. Second line, with a comma.', 1],
        [1, 'Heading, with a comma and "quotes"', 'Ąžuolas ir gydymą', 0],
        [2, 'Another heading with many many words in it', 'Starts with a line break', 1],
    ];

    /** @return iterable<string, array{string, string}> */
    public static function formats(): iterable
    {
        yield 'xls' => ['convert_xls', 'Xls'];
        yield 'xlsx' => ['convert_xlsx', 'Xlsx'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formats')]
    /** @dataProvider formats */
    public function testUnnamedFirstColumnConverts(string $route, string $reader): void
    {
        $owner = $this->createUser('owner');
        $this->client->loginUser($owner);
        $dataset = $this->upload();
        self::assertStringContainsString("@ATTRIBUTE attribute_0 INTEGER\n", file_get_contents($this->path($dataset)));

        // numbers stay numbers (the Xls reader returns 0 as 0.0, hence equals)
        self::assertEquals(self::ROWS, $this->download($dataset, $route, $reader));
    }

    /** @return iterable<string, array{string, string}> */
    public static function textFormats(): iterable
    {
        yield 'csv' => ['convert_csv', ','];
        yield 'tab' => ['convert_tab', "\t"];
        yield 'txt' => ['convert_txt', ' '];
    }

    /** text downloads keep one value per column: text with spaces is quoted, not split into words */
    #[\PHPUnit\Framework\Attributes\DataProvider('textFormats')]
    /** @dataProvider textFormats */
    public function testTextDownloadKeepsColumns(string $route, string $delimiter): void
    {
        $this->client->loginUser($this->createUser('owner'));
        $dataset = $this->upload();

        $this->client->request('GET', '/datasets/'.$dataset->getDatasetId().'/'.$route);
        self::assertResponseIsSuccessful();
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, $this->client->getInternalResponse()->getContent());
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, null, $delimiter, '"', '\\')) !== false) {
            $rows[] = $row;
        }

        self::assertEquals(self::ROWS, $rows);
    }

    /** files converted before the fix get the same name (migration Version20261209130000) */
    public function testNamelessAttributeIsRepaired(): void
    {
        require_once dirname(__DIR__, 2).'/migrations/Version20261209130000.php';
        $file = tempnam(sys_get_temp_dir(), 'arff');
        $data = "0,1.5,2,A\r\n1,2.5,3,B\r\n";
        file_put_contents($file, "@RELATION t\r\n@ATTRIBUTE  INTEGER\r\n@ATTRIBUTE x1 REAL\r\n@attribute  real\r\n@ATTRIBUTE Class {A,B}\r\n@DATA\r\n".$data);

        self::assertTrue(Version20261209130000::fix($file));
        self::assertSame(
            "@RELATION t\r\n@ATTRIBUTE attribute_0 INTEGER\r\n@ATTRIBUTE x1 REAL\r\n@attribute attribute_2 real\r\n@ATTRIBUTE Class {A,B}\r\n@DATA\r\n".$data,
            file_get_contents($file)
        );
        self::assertFalse(Version20261209130000::fix($file), 'a valid file is left alone');
        unlink($file);
    }

    private ?string $name = null;

    protected function tearDown(): void
    {
        if ($this->name) {
            // the uploaded table and its ARFF conversion
            array_map('unlink', glob(static::getContainer()->getParameter('kernel.project_dir').'/public/uploads/datasets/*'.$this->name.'.*'));
        }
        parent::tearDown();
    }

    private function upload(): Dataset
    {
        $this->name = 'convert-test-'.bin2hex(random_bytes(4));
        $csv = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($csv, self::CSV);
        $this->client->request('POST', '/datasets/create.html', ['datasets_newtype' => ['datasetTitle' => $this->name]], [
            'datasets_newtype' => ['file' => new UploadedFile($csv, $this->name.'.csv', 'text/csv', null, true)],
        ]);
        self::assertResponseRedirects();

        $dataset = $this->em()->getRepository(Dataset::class)->findOneBy([], ['datasetId' => 'DESC']);
        self::assertFileExists($this->path($dataset));

        return $dataset;
    }

    /** @return list<list<mixed>> the rows of the downloaded sheet */
    private function download(Dataset $dataset, string $route, string $reader): array
    {
        $this->client->request('GET', '/datasets/'.$dataset->getDatasetId().'/'.$route);
        self::assertResponseIsSuccessful();

        $file = tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($file, $this->client->getInternalResponse()->getContent());
        $rows = IOFactory::createReader($reader)->load($file)->getActiveSheet()->toArray(null, true, false);
        unlink($file);

        return $rows;
    }

    private function path(Dataset $dataset): string
    {
        return static::getContainer()->getParameter('kernel.project_dir').'/public'.$dataset->getFilePath();
    }
}
