-- Migration for Raport Approval Workflow
USE eraport_smp;

ALTER TABLE ringkasan_raport
  ADD COLUMN IF NOT EXISTS status ENUM('draft', 'submitted', 'verified', 'approved', 'published') NOT NULL DEFAULT 'draft';
