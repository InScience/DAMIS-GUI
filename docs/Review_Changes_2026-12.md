# DAMIS GUI – Changes After the Review

**Author:** Haroldas Klangauskas
**Date:** December 2026

## 1. Web Statistics

- Statistics are now public, in the help menu (**?**). Visitor IP addresses are hidden.

## 2. Backups

- A backup is made every night (kept 30 days) and before every update, in `/var/backups/damis/` on the server.
- It contains the database, uploaded files, settings and web statistics. The README explains how to check, copy and restore backups.

## 3. Standard Experiments

- Three standard experiments failed because their data files were lost in the server move. The files were uploaded again, and the experiments run.
- Files used by standard experiments can no longer be deleted.

## 4. Conversion to XLS, TAB and MIDAS Uploads

- Cause: when a file was uploaded, its column separator was guessed wrongly, so texts were split into words. This broke the XLS conversion, made the TAB download look wrong and merged the MIDAS header row.
- Now the separator is detected reliably, texts with commas, quotes or line breaks stay in one column, and an unnamed column gets a name (`attribute_0`).
- Tested with the reviewed file (2,870 rows): XLS and XLSX work. Files uploaded earlier with this problem must be uploaded again.

## 5. RDF and MLP

- These methods need a class column. Choose it with the "Požymių atrinkimas" component ("Klasės požymis") between the data file and RDF/MLP.
- Also fixed: the calculation service did not work after a restart.

## 6. Updating the Containers

- `sudo deploy/update-containers.sh` rebuilds all containers with the latest security updates (backup first, checks at the end). Run it about once a month.
- Tested on the server: about 5 minutes, the site was down only during the restart.

## 7. Calculation Speed

- Using several processors works, but each runs a separate attempt and the best result is kept. It improves the result, not the speed.
- The real cause: each workflow step waited a minute for the next run of the scheduler. Now all steps run at once. Tested: an 8-step experiment took 11 seconds instead of 3 minutes. Starting an experiment can still take up to a minute.
