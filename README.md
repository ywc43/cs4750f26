# Compute Market

## Live Website
https://cs4750f26computemarket.cloud.run/

## To Run
### Cloud Hosting (GCP)

1. Create a MySQL instance (`compute-market`) in Google Cloud SQL in `us-east4` and create the application database (`compute_market`).
2. Connect to the Cloud SQL instance using the `gcloud` CLI:
    ```bash
    gcloud sql connect compute-market --user=root --quiet
    ```
3. Select the database and import `schema.sql`, `sample_data.sql`, and any pending SQL files in `migrations/` (such as `001_wallet_settlement.sql`) to initialize the tables and seed data.
4. Configure the Google Cloud Run service (`cs4750f26`) in `us-east4`, attach the Cloud SQL connection (`cs4750db-516916:us-east4:compute-market`), and set the required database environment variables (database name, username, password, and socket path).
5. Trigger a build and deployment by pushing to the connected GitHub branch via Cloud Build.
6. Wait for Cloud Build to finish building the `php:8.3-apache` container and for Cloud Run to route 100% of traffic to the new revision, then open the public HTTPS URL provided by Cloud Run in a browser to access the live application.
   
### Local Hosting
#### Configure the UVA database

1. Copy `website/db.example.php` to `website/db_dev.php`. It will contain your credentials and is ignored by Git.
2. In `website/db_dev.php`, enter your UVA MySQL host, database name, username, and password. The host is `mysql01.cs.virginia.edu`.
3. Import `schema.sql` and `sample_data.sql`. Make sure its database selection matches your assigned database. Replace `compute_market` with your computing ID.

#### Start the PHP website

1. Install [XAMPP](https://www.apachefriends.org/)
2. Start PHP's built-in development server
    ```powershell
    & "C:\xampp\php\php.exe" -S 127.0.0.1:8000 -t website
    ```
3. Open [http://127.0.0.1:8000](http://127.0.0.1:8000) in your browser
4. Press `Ctrl+C` to stop the server

## Wallet

Run [the wallet migration](migrations/001_wallet_settlement.sql) once against your existing database before enabling trade settlement. For a fresh database, use `schema.sql`.

The migration adds `settlement_id` so each purchase debit and sale credit can be traced to the fill that created it. A unique key prevents the same settlement from being charged or credited twice if trading retries.
