<?php

namespace App\Tests\Functional;

use Damis\DatasetsBundle\Entity\Dataset;

/** Deleting a dataset keeps its file while an experiment example uses it (examples have no workflow tasks). */
class DatasetDeleteTest extends DamisWebTestCase
{
    public function testUnusedDatasetIsDeleted(): void
    {
        $owner = $this->createUser('owner');
        $dataset = $this->createDataset($owner);
        $id = $dataset->getDatasetId();
        $file = $this->filePath($dataset);

        $this->delete($owner, $id);

        self::assertFileDoesNotExist($file);
        self::assertNull($this->em()->find(Dataset::class, $id));
    }

    public function testInputOfExampleIsOnlyHidden(): void
    {
        $author = $this->createAdmin('author');
        $dataset = $this->createDataset($author);
        $this->createExperiment($author, $dataset, 'EXAMPLE');
        $id = $dataset->getDatasetId();
        $file = $this->filePath($dataset);

        $this->delete($author, $id);

        self::assertFileExists($file);
        $this->em()->clear();
        self::assertTrue((bool) $this->em()->find(Dataset::class, $id)->getHidden());
    }

    private function delete($user, int $id): void
    {
        $this->client->loginUser($user);
        $this->client->request('POST', '/datasets/delete.html', ['file-delete-list' => json_encode([$id])]);
        self::assertResponseRedirects();
    }

    private function filePath(Dataset $dataset): string
    {
        return static::getContainer()->getParameter('kernel.project_dir').'/public'.$dataset->getFilePath();
    }
}
