-- =============================================================
-- PTA Registration & Payment Module — Table Setup
-- Database: 2026semester1
-- These tables are also auto-created by pta-utils.php
-- (ensure_pta_tables) on first visit, so running this file is
-- optional but recommended for a clean, reviewed install.
-- =============================================================

CREATE TABLE IF NOT EXISTS `tblptaevent` (
  `eventid` varchar(40) NOT NULL,
  `eventname` varchar(120) NOT NULL,
  `eventdate` date NOT NULL,
  `feeamount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` varchar(20) NOT NULL DEFAULT 'upcoming',
  `branchid` varchar(30) NOT NULL,
  `recordedby` varchar(30) NOT NULL,
  `datetimeentry` datetime NOT NULL,
  PRIMARY KEY (`eventid`),
  KEY `idx_ptaevent_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Snapshot of which students existed in which class for a given event.
-- Names and class names are copied so history survives promotions
-- and class list changes in later terms.
CREATE TABLE IF NOT EXISTS `tblptaroster` (
  `rosterid` varchar(40) NOT NULL,
  `eventid` varchar(40) NOT NULL,
  `studentid` varchar(30) NOT NULL,
  `studentname` varchar(140) NOT NULL,
  `classid` varchar(40) NOT NULL,
  `classname` varchar(80) NOT NULL,
  `batchid` varchar(30) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `datetimeentry` datetime NOT NULL,
  PRIMARY KEY (`rosterid`),
  KEY `idx_ptaroster_event` (`eventid`),
  KEY `idx_ptaroster_event_class` (`eventid`,`classid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Which teacher covers which class for a given event.
-- Many-to-many: one teacher may hold several classes per event.
CREATE TABLE IF NOT EXISTS `tblptaassignment` (
  `assignmentid` varchar(40) NOT NULL,
  `eventid` varchar(40) NOT NULL,
  `teacherid` varchar(30) NOT NULL,
  `classid` varchar(40) NOT NULL,
  `recordedby` varchar(30) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  `datetimeentry` datetime NOT NULL,
  PRIMARY KEY (`assignmentid`),
  KEY `idx_ptaassignment_event` (`eventid`),
  KEY `idx_ptaassignment_teacher` (`teacherid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per DISTINCT parent/guardian per event. Parents are matched
-- primarily by phone number (falls back to exact case-insensitive name),
-- so a parent with several wards is counted once. Check-in rows link here
-- via attendance.parentid.
CREATE TABLE IF NOT EXISTS `tblptaparent` (
  `parentid` varchar(40) NOT NULL,
  `eventid` varchar(40) NOT NULL,
  `parentname` varchar(140) NOT NULL,
  `parentphone` varchar(30) DEFAULT NULL,
  `created` datetime NOT NULL,
  `recordedby` varchar(30) NOT NULL,
  PRIMARY KEY (`parentid`),
  KEY `idx_ptaparent_event` (`eventid`),
  KEY `idx_ptaparent_event_phone` (`eventid`,`parentphone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Check-in record: one row per ward per event (created on first mark,
-- updated while the event is open, locked when the event is closed).
CREATE TABLE IF NOT EXISTS `tblptaattendance` (
  `attendanceid` varchar(40) NOT NULL,
  `eventid` varchar(40) NOT NULL,
  `rosterid` varchar(40) NOT NULL,
  `classid` varchar(40) NOT NULL,
  `teacherid` varchar(30) NOT NULL,
  `parentid` varchar(40) DEFAULT NULL,
  `parentname` varchar(140) DEFAULT NULL,
  `parentphone` varchar(30) DEFAULT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'present',
  `checkintime` datetime DEFAULT NULL,
  `recordedby` varchar(30) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `lastmodified` datetime DEFAULT NULL,
  PRIMARY KEY (`attendanceid`),
  UNIQUE KEY `uq_ptaattendance_roster` (`eventid`,`rosterid`),
  KEY `idx_ptaattendance_event_class` (`eventid`,`classid`),
  KEY `idx_ptaattendance_parent` (`parentid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Money received: one row per RECEIPT. A family may have several receipts
-- (split payments, extra contributions); voiding keeps the row with
-- status='adjusted' so the audit trail is never deleted.
CREATE TABLE IF NOT EXISTS `tblptapayment` (
  `paymentid` varchar(40) NOT NULL,
  `eventid` varchar(40) NOT NULL,
  `attendanceid` varchar(40) NOT NULL,
  `receiptno` varchar(30) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `paymentmethod` varchar(20) NOT NULL DEFAULT 'cash',
  `reference` varchar(60) DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `recordedby` varchar(30) NOT NULL,
  `paymenttime` datetime NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'active',
  PRIMARY KEY (`paymentid`),
  KEY `idx_ptapayment_event` (`eventid`),
  KEY `idx_ptapayment_attendance` (`attendanceid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
