-- Run once only if your fan club was installed before the premium card update.
-- (The app also tries to add these columns automatically on first use.)
ALTER TABLE membership_applications ADD COLUMN contact_email VARCHAR(190) NULL;
ALTER TABLE membership_applications ADD COLUMN membership_type VARCHAR(40) NOT NULL DEFAULT 'Premium Member';
ALTER TABLE membership_applications ADD COLUMN photo_path VARCHAR(255) NULL;
ALTER TABLE membership_applications ADD COLUMN member_code VARCHAR(30) NULL;
ALTER TABLE membership_applications ADD COLUMN valid_till DATE NULL;
ALTER TABLE membership_applications ADD COLUMN card_path VARCHAR(255) NULL;
ALTER TABLE membership_applications ADD COLUMN card_emailed_at DATETIME NULL;
