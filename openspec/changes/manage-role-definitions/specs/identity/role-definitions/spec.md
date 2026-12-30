## ADDED Requirements

### Requirement: Managed business roles
The application SHALL allow a superadministrator to create, copy, edit or archive a business role using the code-defined business permission catalogue. It SHALL preserve assignments and append the actor, time, action and before/after state atomically with each change.

#### Scenario: Role lifecycle
- **WHEN** a superadministrator copies a role, assigns the copy, edits its permissions and archives it
- **THEN** the copy starts without members, only its active permissions contribute to access and its membership and history survive archival and deployment

#### Scenario: Protected operations
- **WHEN** a caller lacks privileged administration, submits a protected role or right, or saves after membership or role changes
- **THEN** neither permissions nor history change

#### Scenario: Operator review
- **WHEN** a superadministrator opens the editor
- **THEN** the editor shows Russian labels, grouped checkboxes and affected user count, and exposes history only with audit access
