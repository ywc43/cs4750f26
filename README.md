# Compute Market

## To Run

### Configure the UVA database

1. Copy `website/db.example.php` to `website/db.php`. It will contain your credentials and is ignored by Git.
2. In `website/db.php`, enter your UVA MySQL host, database name, username, and password. The host is `mysql01.cs.virginia.edu`.
3. Import `schema.sql` and `sample_data.sql`. Make sure its database selection matches your assigned database. Replace `compute_market` with your computing ID.

### Start the PHP website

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
