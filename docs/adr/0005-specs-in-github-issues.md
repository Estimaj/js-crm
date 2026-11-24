# Specs and tickets live in GitHub issues, not in docs/

Specs and their child tickets are GitHub issues, so the repo keeps only durable knowledge: ADRs, the glossary, architecture notes, quality grades, the tech-debt tracker and golden principles. The grill-then-spec flow and `scripts/implement-stack.sh` already read tickets from issues, and a copy in `docs/` would have to stay in step with them. This departs from the harness article, which keeps planning in the repo.
