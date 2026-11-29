.. SPDX-License-Identifier: CC-BY-4.0
   SPDX-FileCopyrightText: Netresearch DTT GmbH

.. include:: /Includes.rst.txt

.. _changelog:

=========
Changelog
=========

This page summarizes the latest release. The development branch also includes
unreleased changes: inspect the `pending changelog fragments
<https://github.com/netresearch/t3x-nr-llm/tree/main/changelog.d>`__ before
assuming a behavior is available in a tagged package.

The `complete changelog
<https://github.com/netresearch/t3x-nr-llm/blob/main/CHANGELOG.md>`__ is the
canonical release ledger. The manual's older highlights are selective and
may omit intermediate versions.

During 0.x, only a release that raises the middle number (0.N → 0.N+1) may
break, and it says what to change in an entry marked BREAKING; features and
fixes ship as 0.N.y releases (:ref:`api-stability`). Review migration notes
before upgrading.

.. toctree::
   :maxdepth: 1

   Changelog/Index

.. _version-0-55-2:

Version 0.55.2 (2026-11-29)
===========================

A paused run no longer executes a writing call whose tool was not offered when
it paused, and current Claude models accept the requests again.

- **Approval at resume:** a writing call whose tool was not offered when the
  run paused for approval is not executed when the tool is offered at the
  resume. See :ref:`ADR-329 <adr-329>`.
- **Claude 4.7 and later:** ``temperature`` and ``top_p`` are left out of the
  requests, which these models refuse with HTTP 400.
- **Version rule:** during 0.x the middle number rises only for a change
  consumers have to act on, so ``^0.55`` admits features and fixes.

Details in the repository :file:`CHANGELOG.md`.
