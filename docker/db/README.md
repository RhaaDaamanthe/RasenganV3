Déposer ici un dump MySQL (`*.sql` ou `*.sql.gz`) : il est chargé automatiquement
au **premier** démarrage de la base (volume vide). Les dumps ne sont pas versionnés.

Pour recharger un dump : `docker compose down -v && docker compose up -d`.

Sans dump, les tables sont créées vides au démarrage (`doctrine:schema:update`).

Le site met environ une minute à répondre après `docker compose up` (composer install +
cache) : suivre `docker compose logs -f app` jusqu'à « Development Server ... started ».
