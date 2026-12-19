-- Additive migration. Apply with a trusted migration identity to an approved target only.
-- Run before deploying the centralized authorization code; missing configuration fails closed.
-- Existing and newly created ordinary Admin accounts default to Write, per owner approval.
ALTER TABLE Admin
  ADD COLUMN security_Level ENUM('Write','Read-Only') NOT NULL DEFAULT 'Write';
-- Runtime account receives no INSERT/UPDATE grant on security_Level.
-- Assign explicit Read-Only through the trusted administrative provisioning process.
