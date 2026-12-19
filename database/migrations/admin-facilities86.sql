-- Append-only facility audit and revision evidence; original facility schema unchanged.
CREATE TABLE NB_FacilityChange (
 change_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
 actor_ID INT NOT NULL,
 operation ENUM('CreateBuilding','UpdateBuilding','CreateRoom') NOT NULL,
 Bldg_ID VARCHAR(8) NOT NULL,
 room_ID VARCHAR(20) NULL,
 predecessor_ID CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
 before_JSON JSON NULL,
 after_JSON JSON NOT NULL,
 recorded_At TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 KEY building_revision(Bldg_ID,recorded_At,change_ID),
 UNIQUE KEY predecessor_once(predecessor_ID),
 FOREIGN KEY(actor_ID) REFERENCES Admin(admin_ID),
 FOREIGN KEY(Bldg_ID) REFERENCES Building(Bldg_ID),
 FOREIGN KEY(room_ID) REFERENCES Room(room_ID),
 FOREIGN KEY(predecessor_ID) REFERENCES NB_FacilityChange(change_ID)
) ENGINE=InnoDB;
