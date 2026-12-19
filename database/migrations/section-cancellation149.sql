-- Additive evidence and durable notification state. Install before the compatible readers/writers.
CREATE TABLE NB_SectionCancellation (
 cancellation_ID char(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 CRN int NOT NULL UNIQUE,
 semester_ID int NOT NULL,
 admin_ID int NOT NULL,
 request_Key char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
 cancelled_At datetime(6) NOT NULL,
 payload_JSON json NOT NULL,
 payload_Hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 FOREIGN KEY(CRN) REFERENCES Course_Section(CRN),
 FOREIGN KEY(semester_ID) REFERENCES Semester(semester_ID),
 FOREIGN KEY(admin_ID) REFERENCES Admin(admin_ID)
) ENGINE=InnoDB;
CREATE TABLE NB_NotificationOutbox (
 notification_ID char(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 cancellation_ID char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 student_ID int NOT NULL,
 recipient varchar(254) NOT NULL,
 subject varchar(255) NOT NULL,
 body_Text text NOT NULL,
 message_Hash char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 delivery_State enum('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
 attempt_Count int unsigned NOT NULL DEFAULT 0,
 next_Attempt datetime(6) NOT NULL,
 lease_Token char(32) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
 lease_Until datetime(6) DEFAULT NULL,
 sent_At datetime(6) DEFAULT NULL,
 UNIQUE KEY one_cancellation_notice(cancellation_ID,student_ID),
 KEY ready_queue(delivery_State,next_Attempt),
 FOREIGN KEY(cancellation_ID) REFERENCES NB_SectionCancellation(cancellation_ID),
 FOREIGN KEY(student_ID) REFERENCES Student(student_ID)
) ENGINE=InnoDB;
CREATE TABLE NB_NotificationDelivery (
 event_ID char(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 notification_ID char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 attempt_No int unsigned NOT NULL,
 outcome enum('sent','retry','failed') NOT NULL,
 recorded_At datetime(6) NOT NULL,
 failure_Code varchar(40) DEFAULT NULL,
 UNIQUE KEY one_attempt_result(notification_ID,attempt_No),
 FOREIGN KEY(notification_ID) REFERENCES NB_NotificationOutbox(notification_ID)
) ENGINE=InnoDB;
CREATE TRIGGER nb_cancellation_immutable_update BEFORE UPDATE ON NB_SectionCancellation FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section cancellation evidence is immutable';
CREATE TRIGGER nb_cancellation_immutable_delete BEFORE DELETE ON NB_SectionCancellation FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section cancellation evidence is immutable';
CREATE TRIGGER nb_delivery_immutable_update BEFORE UPDATE ON NB_NotificationDelivery FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Notification delivery evidence is immutable';
CREATE TRIGGER nb_delivery_immutable_delete BEFORE DELETE ON NB_NotificationDelivery FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Notification delivery evidence is immutable';
DELIMITER $$
CREATE TRIGGER nb_notification_message_immutable BEFORE UPDATE ON NB_NotificationOutbox FOR EACH ROW
BEGIN
 IF NOT(NEW.notification_ID <=> OLD.notification_ID) OR NOT(NEW.cancellation_ID <=> OLD.cancellation_ID) OR NOT(NEW.student_ID <=> OLD.student_ID) OR NOT(NEW.recipient <=> OLD.recipient) OR NOT(NEW.subject <=> OLD.subject) OR NOT(NEW.body_Text <=> OLD.body_Text) OR NOT(NEW.message_Hash <=> OLD.message_Hash) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Queued notification content is immutable'; END IF;
END$$
CREATE TRIGGER nb_notification_immutable_delete BEFORE DELETE ON NB_NotificationOutbox FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Queued notifications must be preserved'$$
CREATE TRIGGER nb_cancelled_enrollment_insert BEFORE INSERT ON Enrollment FOR EACH ROW
BEGIN
 IF EXISTS(SELECT 1 FROM NB_SectionCancellation WHERE CRN=NEW.CRN FOR SHARE) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Registration for a cancelled section is prohibited'; END IF;
END$$
CREATE TRIGGER nb_cancelled_enrollment_update BEFORE UPDATE ON Enrollment FOR EACH ROW
BEGIN
 IF NEW.CRN <> OLD.CRN AND EXISTS(SELECT 1 FROM NB_SectionCancellation WHERE CRN=NEW.CRN FOR SHARE) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Registration for a cancelled section is prohibited'; END IF;
END$$
DELIMITER ;
