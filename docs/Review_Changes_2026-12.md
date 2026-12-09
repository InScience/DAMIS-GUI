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
