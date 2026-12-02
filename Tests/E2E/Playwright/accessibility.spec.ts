/*
 * SPDX-License-Identifier: GPL-2.0-or-later
 * SPDX-FileCopyrightText: Netresearch DTT GmbH
 */

import { test, expect, navigateToLlmModule, navigateToProviders, navigateToConfigurations, navigateToRuns, getModuleFrame } from './fixtures';
import AxeBuilder from '@axe-core/playwright';

/**
 * Accessibility tests for nr_llm TYPO3 backend module.
 *
 * Uses axe-core to test WCAG 2.1 AA compliance.
 * Run with: npm run test:accessibility
 * Or: npx playwright test --grep @accessibility
 *
 * @see https://www.deque.com/axe/
 * @see https://playwright.dev/docs/accessibility-testing
 */
test.describe('Accessibility Tests @accessibility', () => {
  /**
   * Helper to run axe-core analysis on a page/frame.
   * Excludes known TYPO3 backend issues that are outside our control.
   */
  async function runAxeAnalysis(page: any, context: string) {
    const accessibilityScanResults = await new AxeBuilder({ page })
      .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
      // Exclude TYPO3 core backend elements we don't control
      .exclude('.scaffold-modulemenu')
      .exclude('.scaffold-header')
      .exclude('.topbar')
      // Disable aria-hidden-focus rule - Bootstrap modals use tabindex="-1" for
      // programmatic focus combined with aria-hidden="true" when closed, which
      // is a known pattern that triggers this rule but is correct Bootstrap behavior
      .disableRules(['aria-hidden-focus'])
      .analyze();

    // Log violations for debugging
    if (accessibilityScanResults.violations.length > 0) {
      console.log(`\n[${context}] Accessibility violations found:`);
      accessibilityScanResults.violations.forEach((violation) => {
        console.log(`  - ${violation.id}: ${violation.description}`);
        console.log(`    Impact: ${violation.impact}`);
        console.log(`    Nodes: ${violation.nodes.length}`);
        violation.nodes.forEach((node) => {
          console.log(`      Target: ${node.target}`);
          console.log(`      HTML: ${node.html.substring(0, 100)}...`);
        });
      });
    }

    return accessibilityScanResults;
  }

  test.describe('Main Dashboard Module', () => {
    test('should have no critical accessibility violations @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;

      // Navigate to main module
      await page.goto('/typo3/module/nrllm/overview');
      await page.waitForLoadState('networkidle');

      const results = await runAxeAnalysis(page, 'Main Dashboard');

      // Filter for critical and serious violations only
      const criticalViolations = results.violations.filter(
        (v) => v.impact === 'critical' || v.impact === 'serious'
      );

      expect(criticalViolations).toEqual([]);
    });

    test('should have proper heading hierarchy @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToLlmModule(page);

      // Check for h1 heading
      const h1 = moduleFrame.getByRole('heading', { level: 1 });
      await expect(h1).toBeVisible();

      // Verify heading text is descriptive
      const h1Text = await h1.textContent();
      expect(h1Text).toBeTruthy();
      expect(h1Text!.length).toBeGreaterThan(2);
    });

    test('should have accessible action buttons @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToLlmModule(page);

      // Check all buttons have accessible names
      const buttons = moduleFrame.getByRole('button');
      const buttonCount = await buttons.count();

      for (let i = 0; i < buttonCount; i++) {
        const button = buttons.nth(i);
        const name = await button.getAttribute('aria-label') ||
                     await button.getAttribute('title') ||
                     await button.textContent();

        // Each button should have some form of accessible name
        expect(name?.trim().length).toBeGreaterThan(0);
      }
    });
  });

  test.describe('Provider Module', () => {
    test('should have no critical accessibility violations @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;

      await page.goto('/typo3/module/nrllm/providers');
      await page.waitForLoadState('networkidle');

      const results = await runAxeAnalysis(page, 'Providers');

      const criticalViolations = results.violations.filter(
        (v) => v.impact === 'critical' || v.impact === 'serious'
      );

      expect(criticalViolations).toEqual([]);
    });

    test('should have accessible table structure @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToProviders(page);

      // Check if table exists
      const table = moduleFrame.locator('table');
      const hasTable = await table.isVisible().catch(() => false);

      if (hasTable) {
        // Table should have thead
        const thead = table.locator('thead');
        await expect(thead).toBeVisible();

        // Table headers should exist
        const ths = table.locator('th');
        const thCount = await ths.count();
        expect(thCount).toBeGreaterThan(0);
      }
    });

    test('should have accessible modal dialogs @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToProviders(page);

      const testButton = moduleFrame.locator('.js-test-connection').first();
      if (await testButton.count() === 0) {
        test.skip();
        return;
      }

      // The connection test opens core's modal in the top document; the
      // module frame carries no modal markup of its own.
      await testButton.click();
      const modal = page.locator('.t3js-modal').first();
      await expect(modal).toBeVisible();

      const results = await new AxeBuilder({ page }).include('.t3js-modal').analyze();
      const critical = results.violations.filter((v) => v.impact === 'critical' || v.impact === 'serious');
      expect(critical).toEqual([]);
    });
  });

  test.describe('Model Module', () => {
    test('should have no critical accessibility violations @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;

      await page.goto('/typo3/module/nrllm/models');
      await page.waitForLoadState('networkidle');

      const results = await runAxeAnalysis(page, 'Models');

      const criticalViolations = results.violations.filter(
        (v) => v.impact === 'critical' || v.impact === 'serious'
      );

      expect(criticalViolations).toEqual([]);
    });
  });

  test.describe('Configuration Module', () => {
    test('should have no critical accessibility violations @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;

      await page.goto('/typo3/module/nrllm/configurations');
      await page.waitForLoadState('networkidle');

      const results = await runAxeAnalysis(page, 'Configurations');

      const criticalViolations = results.violations.filter(
        (v) => v.impact === 'critical' || v.impact === 'serious'
      );

      expect(criticalViolations).toEqual([]);
    });

    test('should have accessible form fields @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToConfigurations(page);

      // Try to navigate to create form
      const newButton = moduleFrame.getByRole('link', { name: /New Configuration/i });
      const hasNewButton = await newButton.isVisible().catch(() => false);

      if (hasNewButton) {
        // The module frame navigates to the FormEngine form; the reads below do not retry
        const formLoaded = page.waitForEvent('framenavigated', {
          predicate: (frame) => frame.parentFrame() === page.mainFrame(),
        });
        await newButton.click();
        await (await formLoaded).waitForLoadState('domcontentloaded');

        const formFrame = getModuleFrame(page);

        // Check form inputs have labels
        const inputs = formFrame.locator('input[type="text"], textarea, select');
        const inputCount = await inputs.count();

        for (let i = 0; i < inputCount; i++) {
          const input = inputs.nth(i);
          const inputId = await input.getAttribute('id');
          const ariaLabel = await input.getAttribute('aria-label');
          const ariaLabelledby = await input.getAttribute('aria-labelledby');

          if (inputId) {
            // Check for associated label
            const label = formFrame.locator(`label[for="${inputId}"]`);
            const hasLabel = await label.count() > 0;
            const hasAriaLabel = !!ariaLabel || !!ariaLabelledby;

            // Input should have either a label or aria-label
            expect(hasLabel || hasAriaLabel).toBe(true);
          }
        }
      }
    });
  });

  test.describe('Setup Wizard Module', () => {
    test('should have no critical accessibility violations @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;

      await page.goto('/typo3/module/nrllm/wizard');
      await page.waitForLoadState('networkidle');

      const results = await runAxeAnalysis(page, 'Setup Wizard');

      const criticalViolations = results.violations.filter(
        (v) => v.impact === 'critical' || v.impact === 'serious'
      );

      expect(criticalViolations).toEqual([]);
    });
  });

  test.describe('Color Contrast', () => {
    test('should have sufficient color contrast in main module @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;

      await page.goto('/typo3/module/nrllm/overview');
      await page.waitForLoadState('networkidle');

      const results = await new AxeBuilder({ page })
        .withTags(['wcag2aa'])
        .options({
          rules: {
            'color-contrast': { enabled: true },
          },
        })
        .analyze();

      const contrastViolations = results.violations.filter(
        (v) => v.id === 'color-contrast'
      );

      // Log contrast issues if any
      if (contrastViolations.length > 0) {
        console.log('\nColor contrast violations:');
        contrastViolations.forEach((v) => {
          v.nodes.forEach((node) => {
            console.log(`  - ${node.target}: ${node.failureSummary}`);
          });
        });
      }

      expect(contrastViolations).toEqual([]);
    });
  });

  test.describe('Keyboard Navigation', () => {
    test('should support keyboard navigation through main module @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToLlmModule(page);

      // Start on the first control of the module document (the doc header
      // comes before the module body in its DOM) and reach the first link of
      // the module body with Tab alone: a link taken out of the tab order
      // fails here, even though a script could still focus it.
      const start = moduleFrame.getByRole('button').first();
      const firstLink = moduleFrame.locator('.module-body').getByRole('link').first();
      await start.focus();
      await expect(start).toBeFocused();

      let reached = false;
      for (let presses = 0; presses < 25 && !reached; presses++) {
        await page.keyboard.press('Tab');
        reached = await firstLink.evaluate((el) => el === el.ownerDocument.activeElement);
      }
      expect(reached, 'Tab never reached the first module link').toBe(true);
      await expect(firstLink).toBeFocused();

      // ...and Tab moves on to another visible element of the module.
      // `:focus` only matches while the iframe document holds focus, so a
      // Tab that left the module, or went nowhere, fails here.
      await page.keyboard.press('Tab');
      await expect(firstLink).not.toBeFocused();
      const focused = moduleFrame.locator(':focus');
      await expect(focused).toHaveCount(1);
      await expect(focused).toBeVisible();
    });

    test('should have visible focus indicators @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToLlmModule(page);
      const iframeBox = await page.locator('iframe').first().boundingBox();
      expect(iframeBox, 'module iframe has no layout box').not.toBeNull();

      // Every keyboard-focusable control of the module body must change what
      // is painted when it takes focus. Comparing pixels, not computed styles,
      // also rejects a transparent outline or shadow. The doc header above the
      // body is TYPO3 core markup and is not covered here.
      const controls = moduleFrame
        .locator('.module-body')
        .locator('a[href], button, input, select, textarea, [tabindex]');
      const count = await controls.count();
      expect(count).toBeGreaterThan(0);

      const pad = 8;
      const unpainted: string[] = [];
      let checked = 0;
      for (let i = 0; i < count; i++) {
        const control = controls.nth(i);
        // The painted area is the control itself, or for a zero-size anchor
        // (a card's stretched link) the nearest ancestor that has a box: that
        // card is where its focus is drawn.
        const area = await control.evaluate((el) => {
          const html = el as HTMLElement;
          if (html.tabIndex < 0 || html.matches(':disabled') || !el.checkVisibility({ visibilityProperty: true })) {
            return null;
          }
          let painted: Element | null = el;
          while (painted && (painted.getBoundingClientRect().width === 0 || painted.getBoundingClientRect().height === 0)) {
            painted = painted.parentElement;
          }
          if (!painted) {
            return null;
          }
          // `instant`: the backend scrolls smoothly, and a rect read mid-scroll
          // points outside the viewport.
          painted.scrollIntoView({ block: 'center', behavior: 'instant' });
          const r = painted.getBoundingClientRect();
          return {
            x: r.x, y: r.y, width: r.width, height: r.height,
            label: (el.getAttribute('aria-label') || el.textContent || el.tagName).trim().replace(/\s+/g, ' ').slice(0, 40),
          };
        });
        if (area === null) {
          continue;
        }
        const clip = {
          x: Math.max(0, iframeBox!.x + area.x - pad),
          y: Math.max(0, iframeBox!.y + area.y - pad),
          width: area.width + 2 * pad,
          height: area.height + 2 * pad,
        };

        const unfocused = await page.screenshot({ clip, animations: 'disabled' });
        await control.focus();
        const focusVisible = await control.evaluate((el) => el === el.ownerDocument.activeElement && el.matches(':focus-visible'));
        const focused = await page.screenshot({ clip, animations: 'disabled' });
        await control.blur();
        checked++;

        if (!focusVisible || focused.equals(unfocused)) {
          unpainted.push(`${i}: "${area.label}"${focusVisible ? '' : ' (not :focus-visible)'}`);
        }
      }

      expect(checked, 'no focusable control was measured').toBeGreaterThan(0);
      expect(unpainted, 'controls whose focus changes no pixel').toEqual([]);
    });
  });

  test.describe('ARIA Landmarks', () => {
    test('should have proper landmark regions @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;

      await page.goto('/typo3/module/nrllm/overview');
      await page.waitForLoadState('networkidle');

      const results = await new AxeBuilder({ page })
        .withTags(['wcag2a'])
        .options({
          rules: {
            'landmark-one-main': { enabled: true },
            'region': { enabled: true },
          },
        })
        .analyze();

      // Check for landmark-related violations
      const landmarkViolations = results.violations.filter(
        (v) => v.id.includes('landmark') || v.id === 'region'
      );

      // Note: TYPO3 backend structure may not have perfect landmarks
      // We check for critical issues only
      const criticalLandmarkIssues = landmarkViolations.filter(
        (v) => v.impact === 'critical'
      );

      expect(criticalLandmarkIssues).toEqual([]);
    });
  });

  test.describe('Agent Runs Module', () => {
    test('should have no critical accessibility violations @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;

      await page.goto('/typo3/module/nrllm/runs');
      await page.waitForLoadState('networkidle');

      const results = await runAxeAnalysis(page, 'Agent Runs');

      const criticalViolations = results.violations.filter(
        (v) => v.impact === 'critical' || v.impact === 'serious'
      );

      expect(criticalViolations).toEqual([]);
    });

    test('should have an h1 plus the two section landmarks @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToRuns(page);

      // ADR-109 heading hierarchy: h1 "Agent Runs" -> h2 "Awaiting your
      // decision" (waiting section) + h2 "Recent runs" (terminal section).
      await expect(moduleFrame.getByRole('heading', { level: 1 })).toContainText('Agent Runs');
      await expect(moduleFrame.getByRole('heading', { level: 2, name: 'Awaiting your decision' })).toBeVisible();
      await expect(moduleFrame.getByRole('heading', { level: 2, name: 'Recent runs' })).toBeVisible();

      // Both sections expose a labelled region (aria-labelledby on <section>).
      const regions = moduleFrame.getByRole('region');
      expect(await regions.count()).toBeGreaterThanOrEqual(2);
    });

    test('should render the recent-runs table with header cells when present @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToRuns(page);

      // The terminal-runs table is a real <table> with a <caption>, <thead> and
      // scoped <th>s; on a fresh instance it may show the empty-state text
      // instead — either is accessible.
      const table = moduleFrame.locator('table');
      const hasTable = await table.first().isVisible().catch(() => false);

      if (hasTable) {
        await expect(table.first().locator('thead')).toBeVisible();
        expect(await table.first().locator('th[scope="col"]').count()).toBeGreaterThan(0);
      }
    });

    // These two exercise the actual approve/deny and schema-input FORMS. They
    // rely on the two waiting runs seeded before the suite runs (CI:
    // Tests/E2E/seed-and-test.sh). The axe scan above covers them too once
    // present; here we assert the semantics and keyboard operability directly.
    test('should expose accessible approve/deny controls for a waiting run @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToRuns(page);

      const approve = moduleFrame.getByRole('button', { name: 'Approve' }).first();
      const deny = moduleFrame.getByRole('button', { name: 'Deny' }).first();
      await expect(approve).toBeVisible();
      await expect(deny).toBeVisible();

      // Native <button>s are keyboard-operable and carry an accessible name.
      await approve.focus();
      await expect(approve).toBeFocused();

      // Approve/Deny sit in a labelled decision group (role=group + aria-label).
      await expect(moduleFrame.getByRole('group', { name: /Decision for run/ }).first()).toBeVisible();
    });

    test('should render an accessible schema input form for a waiting run @accessibility', async ({ authenticatedPage }) => {
      const page = authenticatedPage;
      const moduleFrame = await navigateToRuns(page);

      // The input run renders a <fieldset> with a <legend> and per-field <label>s.
      await expect(moduleFrame.locator('fieldset').first()).toBeVisible();

      // Every schema field is reachable by its native <label for> association.
      const reason = moduleFrame.getByLabel('Reason', { exact: false }).first();
      await expect(reason).toBeVisible();
      await reason.focus();
      await expect(reason).toBeFocused();

      await expect(moduleFrame.getByLabel('Confirm', { exact: false }).first()).toBeVisible();
      await expect(moduleFrame.getByRole('button', { name: 'Submit input' }).first()).toBeVisible();
    });
  });
});
