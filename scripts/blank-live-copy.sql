-- Clears from a copy of the live database whatever could sign someone in, or have a site
-- run on the copy call Danbooru. `task db:pull` runs it on the host, on a snapshot, before
-- anything is downloaded, in one transaction with foreign keys off. What people made is
-- kept: media, tags, lists, searches and usernames.
--
-- A migration that adds such a column adds it here too. BlankLiveCopyTest runs this file on
-- a migrated database and fails over a column it misses.

-- Sign-in sessions and passkeys.
DELETE FROM sessions;
DELETE FROM passkeys;

-- No password matches an empty hash. The remember token keeps a browser signed in.
UPDATE users SET password = '', remember_token = NULL;

-- Queued work, which a worker on this machine would run: tag imports ask Danbooru, signed
-- in as the owner. A failed job keeps its error's whole text, whatever that holds.
DELETE FROM jobs;
DELETE FROM job_batches;
DELETE FROM failed_jobs;
