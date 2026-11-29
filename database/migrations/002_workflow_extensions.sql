-- Migration 002: Workflow Extensions (E2 Maker-Checker, E3 Transfer, E4 Reversal)
-- Adds 'submitted' status to inventory_documents, return_reason, and reference_document_id.

ALTER TABLE inventory_documents
    MODIFY status ENUM('draft','submitted','posted','cancelled') NOT NULL DEFAULT 'draft',
    ADD COLUMN return_reason TEXT NULL AFTER note,
    ADD COLUMN reference_document_id INT NULL AFTER return_reason,
    ADD CONSTRAINT fk_inventory_documents_ref FOREIGN KEY (reference_document_id) REFERENCES inventory_documents(id) ON DELETE SET NULL;

INSERT INTO schema_migrations(version) VALUES ('002_workflow_extensions');
