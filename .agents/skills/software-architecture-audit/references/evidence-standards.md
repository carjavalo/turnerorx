# Evidence and confidence standards

Evidence priority:
1. Executable source and configuration.
2. Tests that exercise the implementation.
3. Build/deployment manifests and infrastructure definitions.
4. Documentation corroborated by code.
5. Uncorroborated documentation or comments (weak evidence).

Confidence:
- High: directly traced across relevant implementation and corroborating evidence.
- Medium: supported by source but one or more links are unverified.
- Low: indirect evidence, incomplete repository, or ambiguous implementation.

Use path and line ranges whenever the tool supports them. Quote only small relevant snippets. Redact all secrets and personal data. Never invent line numbers or claim runtime verification when only static inspection was performed.
