GRANT INSERT(Bldg_ID,Bldg_Name,building_Usage),UPDATE(Bldg_Name,building_Usage) ON northbridge_ow_rebuild_2026_86.Building TO 'nb_facilities86'@'127.0.0.1';
GRANT INSERT(room_ID,Bldg_ID,room_Number,room_Type) ON northbridge_ow_rebuild_2026_86.Room TO 'nb_facilities86'@'127.0.0.1';
GRANT SELECT,INSERT(lecture_ID,avail_Seats) ON northbridge_ow_rebuild_2026_86.Lecture TO 'nb_facilities86'@'127.0.0.1';
GRANT SELECT,INSERT(lab_ID,no_Of_Workstations) ON northbridge_ow_rebuild_2026_86.Lab TO 'nb_facilities86'@'127.0.0.1';
GRANT INSERT(office_ID,No_Of_Desks) ON northbridge_ow_rebuild_2026_86.Office TO 'nb_facilities86'@'127.0.0.1';
GRANT SELECT,INSERT(change_ID,actor_ID,operation,Bldg_ID,room_ID,predecessor_ID,before_JSON,after_JSON) ON northbridge_ow_rebuild_2026_86.NB_FacilityChange TO 'nb_facilities86'@'127.0.0.1';
-- No facility DELETE, room/subtype UPDATE, building ID UPDATE, office reassignment or DDL.
