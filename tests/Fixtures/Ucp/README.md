# UCP's schemas

`schemas/` holds the JSON Schemas of the Universal Commerce Protocol, release 2026-08-25, as published at
`https://ucp.dev/2026-08-25/schemas/` (Apache License 2.0, © the UCP authors), unchanged. The integration tests
check the shop's answers against them (`tests/Integration/UcpSchemas.php`, PLAN 675).

For a new release: fetch the schemas of that release with everything they refer to into a folder beside this
one, and point `UcpSchemas` at it.
