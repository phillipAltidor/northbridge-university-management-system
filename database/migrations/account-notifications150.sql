-- Durable account mail is separate from cancellation notices: no Student-only FK or plaintext reset code.
CREATE TABLE NB_AccountNotification (
 notification_ID char(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 request_ID char(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
 user_ID int NOT NULL,
 kind enum('reset-code','password-changed') NOT NULL,
 key_ID varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sealed_Payload text NOT NULL,
 payload_Hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 created_At datetime(6) NOT NULL,
 delivery_State enum('pending','sending','sent','failed','expired') NOT NULL DEFAULT 'pending',
 attempt_Count int unsigned NOT NULL DEFAULT 0,
 next_Attempt datetime(6) NOT NULL,
 lease_Token char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
 lease_Until datetime(6) DEFAULT NULL,
 sent_At datetime(6) DEFAULT NULL,
 UNIQUE KEY one_account_notice(request_ID,kind),
 KEY account_mail_ready(delivery_State,next_Attempt),
 FOREIGN KEY(request_ID) REFERENCES Password_Reset(request_ID),
 FOREIGN KEY(user_ID) REFERENCES User(user_ID)
) ENGINE=InnoDB;
CREATE TABLE NB_AccountNotificationDelivery (
 event_ID char(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 notification_ID char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 attempt_No int unsigned NOT NULL,
 outcome enum('sent','retry','failed','expired') NOT NULL,
 recorded_At datetime(6) NOT NULL,
 failure_Code varchar(40) DEFAULT NULL,
 UNIQUE KEY one_account_delivery_attempt(notification_ID,attempt_No),
 FOREIGN KEY(notification_ID) REFERENCES NB_AccountNotification(notification_ID)
) ENGINE=InnoDB;
DELIMITER $$
CREATE TRIGGER nb_account_notification_content BEFORE UPDATE ON NB_AccountNotification FOR EACH ROW
BEGIN
 IF NOT(NEW.notification_ID <=> OLD.notification_ID) OR NOT(NEW.request_ID <=> OLD.request_ID) OR NOT(NEW.user_ID <=> OLD.user_ID) OR NOT(NEW.kind <=> OLD.kind) OR NOT(NEW.key_ID <=> OLD.key_ID) OR NOT(NEW.sealed_Payload <=> OLD.sealed_Payload) OR NOT(NEW.payload_Hash <=> OLD.payload_Hash) OR NOT(NEW.created_At <=> OLD.created_At) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Account notification content is immutable'; END IF;
END$$
CREATE TRIGGER nb_account_notification_delete BEFORE DELETE ON NB_AccountNotification FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Account notification evidence must be preserved'$$
CREATE TRIGGER nb_account_delivery_update BEFORE UPDATE ON NB_AccountNotificationDelivery FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Account delivery evidence is immutable'$$
CREATE TRIGGER nb_account_delivery_delete BEFORE DELETE ON NB_AccountNotificationDelivery FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Account delivery evidence is immutable'$$
DELIMITER ;
