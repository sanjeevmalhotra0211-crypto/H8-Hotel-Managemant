HOTEL GUEST CRM - FIXED INSTALLER

1. Upload/extract all files to hosting.
2. Open /install.php.
3. Enter the exact MySQL database host, database name, username and password supplied by your hosting panel.
4. Enter admin details and click Install / Repair CRM.
5. The installer now saves the database credentials into config/database.php. This fixes the common problem where installation succeeds but the main site still says "Database connection failed".
6. Click Open CRM Login or open /login.php.
7. Admin can create Agents and Rooms; agents use the same login with agent permissions.
8. If you reinstall/repair, use the same database details and admin username/password.
9. After verifying the CRM, remove/rename install.php for production security. Keep config/database.php because the application needs it.

IMPORTANT: Menu links are base-path safe and work at the domain root or inside a subfolder.

IMPORTANT: If your hosting uses a database/user prefix (for example cpuser_hotel_crm), enter the exact full database name and full database username from cPanel/hosting panel.


NEW RATE & BOOKING SOURCE FEATURES
- Admin room price remains the default master price.
- During guest check-in, Agent/Admin can edit the actual Guest Room Rent/Night; this is stored on the guest and used for pending-balance calculations.
- Booking Type supports Direct or Online.
- Online bookings include an Online Booking Site field (e.g. Booking.com/MakeMyTrip).
- Existing databases are automatically migrated when config/config.php connects successfully, and install.php also performs the migration.


V10 Finance Modules
- Daily Expenses: Cash/UPI/Card/Bank Transfer/Other, category, date/time, monthly totals.
- Guest Bills: add room-wise extra charges for active guests; charges increase guest total/pending balance.
- Checkout remains blocked while any guest balance is pending.
- Existing database is preserved; installer/runtime migration creates expenses and guest_bills tables automatically.
