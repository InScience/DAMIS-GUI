# DAMIS GUI – Changes After the Review

**Author:** Haroldas Klangauskas
**Date:** December 2026

## 1. Web Statistics

- The statistics are now available to everyone. Before, only administrators could open them.
- They moved from the administration menu to the help menu (**?**), next to the user guide and the FAQ.
- Visitor IP addresses are no longer shown, because the page is now public. Visitor counts and the other figures are still shown.
- Pages of earlier months were updated in the same way.

## 2. Backups

- Backups are stored on the server itself, outside Docker, in `/var/backups/damis/`. A backup is made every night and kept for 30 days, and one is also made before every update.
- Each backup contains the database, the uploaded files, the settings and, since this change, the web statistics history.
- The README now has a separate "Backups" section. It describes where the backups are, what they contain, how to check that they run, how to copy them to another computer and how to restore them.

## 3. Standard Experiments

- Three of the four standard experiments (RDF, Norm_stub_duom_analize, exampleAlgorithm) failed because their data files had been uploaded before the system was moved to the current server and were never copied over.
- The same files were uploaded again in January 2026. The standard experiments now use these copies, so they run again.
- A data file used by a standard experiment can no longer be deleted accidentally. Its author can remove it from their list, but the file is kept.

## 4. Conversion to XLS

- The file in question (a table of news headlines) was read incorrectly when uploaded. The system guessed the separator between columns from a single line in the middle of the file, and because the headlines contain many spaces, it chose the space. Each headline was split into words, so the table had no correct columns and the conversion to XLS failed.
- The separator is now chosen by checking the first lines of the file: the comma, semicolon, tab or space that gives every line the same number of columns. Text in quotes (for example a headline with commas) is not split.
- Text containing commas, quotes, spaces or line breaks is now stored correctly, so it stays in one column. Line breaks inside a text become spaces, because the ARFF format keeps each row on one line.
- Files saved by Excel as "CSV UTF-8" start with an invisible marker. It is now removed, so the first column name is read correctly.
- A column without a name (usually the first column with row numbers) gets a name by its position: the first column is `attribute_0`, the second `attribute_1`, and so on. Files uploaded earlier with such a column were corrected.
- Column names in the downloads keep their original upper and lower case letters.
- Files that were already uploaded incorrectly cannot be repaired automatically. They have to be uploaded again.
- The same cause made the TAB download look as if tabs were simply put in place of spaces: every word had become a separate column. With the columns read correctly, the TAB, CSV and TXT downloads keep each text in one column.
- Uploading from MIDAS uses the same conversion, so the header row is no longer merged into one column.
- Tested with the reviewed file: all 2,870 rows and 4 columns are read, and both the XLS and XLSX downloads work.

## 5. RDF and MLP

- RDF and MLP are classification methods, so the data must say which column is the class. The standard experiments work because their data files already contain a class column. Data uploaded as CSV, TXT or XLS has no class column marked, so the calculation stopped with "File is not valid. No class attribute".
- To use RDF or MLP with your own data, put the "Požymių atrinkimas" (feature selection) component between the data file and RDF/MLP and choose the class column in "Klasės požymis". Tested: with the iris data, both RDF and MLP finish this way.
- While testing, another problem was found and fixed: after the calculation service was restarted (for example after a server reboot), it could not run any calculations until it was reinstalled. It now starts correctly after a restart; this was checked on the server by restarting the service.

## 6. Updating the Containers

- New script `deploy/update-containers.sh` updates all containers with one command: `sudo deploy/update-containers.sh`.
- It downloads the newest ready-made images (MySQL) and rebuilds the system's own images from scratch, so the software inside them gets the latest security updates. Then the containers are recreated from the new images. The code of the system is not changed.
- As with every update, a backup is made first, the script does not run while an experiment is being calculated, and the site is checked automatically at the end.
- Old images are removed afterwards, so they do not fill up the disk.
- The README describes when to run it (about once a month, or after a security notice).
- Tested on the server: the full update took about five minutes, the site was unavailable only while the containers restarted, all automatic checks passed and 1.1 GB of old images was removed.

## 7. Calculation Speed and Parallel Computation

- Parallel computation works: when "Processor number" is above 1, the calculation runs on that many processors (up to 4, the number of processors of the server). This applies to SMACOF-MDS, SAMANN, SOM and MLP.
- It does not make a calculation faster. Each processor runs the whole algorithm from a different random starting point, and the result with the smallest error is kept. Tested: with 4 processors all 4 were fully used, the calculation took the same time (58 s) and gave a slightly smaller error. The algorithms were written this way originally.
- The slowness had another cause. Experiments are started by a job that runs once a minute, and each run did only the steps that were ready when it started. Every next step of a workflow waited for the next minute, so an experiment whose calculations take about one second needed two to three minutes.
- Now one run continues until all ready steps of the experiment are done. Tested: the standard experiment with 8 steps finished in about 2 seconds instead of three runs. An experiment now starts within a minute after "Execute" is clicked.
