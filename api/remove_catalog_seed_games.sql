USE gamecreators;

START TRANSACTION;

SET @gc_catalog_creator_id = (
  SELECT id
  FROM users
  WHERE username = 'gc_catalog_seed'
  LIMIT 1
);

DELETE FROM reports
WHERE (target_type = 'game'
  AND target_id IN (
    SELECT id
    FROM games
    WHERE creator_id = @gc_catalog_creator_id
  ))
   OR (target_type = 'review'
  AND target_id IN (
    SELECT r.id
    FROM reviews r
    JOIN games g ON g.id = r.game_id
    WHERE g.creator_id = @gc_catalog_creator_id
  ))
   OR (target_type = 'comment'
  AND target_id IN (
    SELECT c.id
    FROM comments c
    JOIN games g ON g.id = c.game_id
    WHERE g.creator_id = @gc_catalog_creator_id
  ));

DELETE FROM games
WHERE creator_id = @gc_catalog_creator_id;

COMMIT;
