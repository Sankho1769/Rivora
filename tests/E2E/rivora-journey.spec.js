const { randomUUID } = require('node:crypto');
const path = require('node:path');
const AxeBuilder = require('@axe-core/playwright').default;
const { test, expect } = require('@playwright/test');

test('database readiness responds with a safe status and request ID', async ({ request }) => {
  const response = await request.get('/health.php');
  expect(response.status()).toBe(200);
  expect(response.headers()['content-type']).toContain('application/json');
  const requestId = response.headers()['x-request-id'];
  expect(requestId).toMatch(/^[a-f0-9]{32}$/);
  expect(await response.json()).toEqual({ status: 'ok', request_id: requestId });
});

test('readiness endpoint rejects non-GET requests without exposing internals', async ({ request }) => {
  const response = await request.post('/health.php');
  expect(response.status()).toBe(405);
  expect(response.headers().allow).toBe('GET');
  const body = await response.json();
  expect(body.status).toBe('method_not_allowed');
  expect(body.request_id).toMatch(/^[a-f0-9]{32}$/);
  expect(JSON.stringify(body)).not.toMatch(/password|token|C:\\xampp/i);
});

function trackBrowserIssues(page, issues) {
  page.on('pageerror', error => issues.push(`Page error: ${error.message}`));
  page.on('console', message => {
    if (message.type() === 'error') issues.push(`Console error: ${message.text()}`);
  });
  page.on('requestfailed', request => {
    if (!request.failure()?.errorText.includes('ERR_ABORTED')) {
      const requestUrl = request.url().replace(/([?&]token=)[^&#]*/gi, '$1[redacted]');
      issues.push(`Request failed: ${requestUrl}`);
    }
  });
}

async function register(page, name, username, email, password) {
  await page.goto('/auth/register.php');
  await page.getByLabel('Full name').fill(name);
  await page.getByLabel('Username', { exact: false }).fill(username);
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByLabel('Confirm password').fill(password);
  await page.getByRole('button', { name: /Create account/ }).click();
  await expect(page).toHaveURL(/\/index\.php$/);
}

async function login(page, identifier, password) {
  await page.goto('/auth/login.php');
  await page.getByLabel('Email or username').fill(identifier);
  await page.getByLabel('Password').fill(password);
  await page.getByRole('button', { name: /Sign in/ }).click();
}

async function logout(page) {
  await page.locator('.profile-menu summary').click();
  await page.getByRole('button', { name: 'Sign out' }).click();
}

async function assertAccessible(page) {
  await expect(page.locator('body')).toHaveCSS('opacity', '1');
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .analyze();
  const findings = results.violations.map(violation => {
    const groups = new Map();
    for (const node of violation.nodes) {
      const explanation = node.failureSummary || 'No failure summary provided by axe-core.';
      const group = groups.get(explanation) || { explanation, count: 0, examples: [] };
      group.count += 1;
      if (group.examples.length < 5) group.examples.push(...node.target);
      groups.set(explanation, group);
    }

    return {
      id: violation.id,
      impact: violation.impact,
      groups: Array.from(groups.values())
    };
  });
  expect(findings, JSON.stringify(findings, null, 2)).toEqual([]);
}

test('guest, member, and administrator journeys work in the isolated database', async ({ page, browser }) => {
  test.setTimeout(120_000);
  const issues = [];
  trackBrowserIssues(page, issues);
  const token = randomUUID().replaceAll('-', '').slice(0, 10);
  const password = `Rivora-${token}-Pw!`;
  const adminPassword = process.env.RIVORA_CI_ADMIN_PASSWORD;
  const memberOne = {
    name: `CI Member ${token}`,
    username: `member_${token}`,
    email: `member-${token}@example.invalid`
  };
  const memberTwo = {
    name: `CI Reply ${token}`,
    username: `reply_${token}`,
    email: `reply-${token}@example.invalid`
  };
  const image = path.resolve(__dirname, '../../Rivora-assets/illustrations/success.png');

  await page.setViewportSize({ width: 1365, height: 900 });
  await page.goto('/');
  await expect(page.getByRole('heading', { name: /Good conversations begin here/ })).toBeVisible();
  await expect(page.getByRole('navigation', { name: 'Main navigation' })).toContainText('Discussions');
  await page.keyboard.press('Tab');
  await expect(page.locator('.skip-link')).toBeFocused();
  await assertAccessible(page);

  await page.getByRole('button', { name: /Write a new post/i }).click();
  await expect(page).toHaveURL(/\/auth\/login\.php\?next=/);

  await page.goto('/');
  await page.getByRole('button', { name: 'Switch to dark theme' }).click();
  await expect(page.locator('body')).toHaveAttribute('data-theme', 'dark');
  await page.reload();
  await expect(page.locator('body')).toHaveAttribute('data-theme', 'dark');
  await page.getByRole('button', { name: 'Switch to light theme' }).click();
  await expect(page.locator('body')).not.toHaveAttribute('data-theme', 'dark');

  await page.setViewportSize({ width: 390, height: 844 });
  await page.getByRole('button', { name: 'Menu' }).click();
  await expect(page.getByRole('button', { name: 'Menu' })).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('#main-nav')).toBeVisible();
  const pageWidths = await page.evaluate(() => ({
    content: document.documentElement.scrollWidth,
    viewport: window.innerWidth
  }));
  expect(pageWidths.content).toBeLessThanOrEqual(pageWidths.viewport);
  await page.setViewportSize({ width: 1365, height: 900 });

  await register(page, memberOne.name, memberOne.username, memberOne.email, password);
  await expect(page.getByText('Your account is ready.')).toBeVisible();
  await page.getByRole('button', { name: /Write a new post/i }).click();
  await expect(page).toHaveURL(/\/posts\/create\.php$/);
  const originalTitle = `CI E2E discussion ${token}`;
  await page.getByLabel('Discussion title').fill(originalTitle);
  await page.getByLabel('Category').selectOption({ label: 'General' });
  await page.locator('textarea[name="content"]').fill(
    `A synthetic discussion for Rivora browser testing. <script>window.rivoraTestXss = true</script>`
  );
  await page.locator('input[name="attachment"]').setInputFiles(image);
  const submission = await page.locator('form.content-form').evaluate(form => ({
    csrf_token: form.elements.namedItem('csrf_token').value,
    submission_token: form.elements.namedItem('submission_token').value,
    title: form.elements.namedItem('title').value,
    category_id: form.elements.namedItem('category_id').value,
    content: form.elements.namedItem('content').value
  }));
  await page.getByRole('button', { name: /Publish discussion/ }).click();
  await expect(page.getByRole('heading', { name: originalTitle })).toBeVisible();
  const slug = new URL(page.url()).searchParams.get('slug');
  const discussionId = await page.getByRole('button', { name: 'Upvote discussion' }).getAttribute('data-id');
  expect(slug).toBeTruthy();
  expect(discussionId).toBeTruthy();
  const duplicateSubmissionUrl = new URL('posts/create.php', page.url()).toString();
  const duplicateSubmissions = await Promise.all([
    page.request.post(duplicateSubmissionUrl, { form: submission }),
    page.request.post(duplicateSubmissionUrl, { form: submission })
  ]);
  for (const response of duplicateSubmissions) {
    expect(response.status()).toBe(200);
    expect(new URL(response.url()).searchParams.get('slug')).toBe(slug);
  }
  await expect(page.locator('.thread-attachment img')).toBeVisible();
  await expect(page.locator('.thread-content')).toContainText('<script>window.rivoraTestXss = true</script>');
  expect(await page.evaluate('window.rivoraTestXss || false')).toBe(false);

  await page.getByRole('link', { name: 'Edit', exact: true }).click();
  const editedTitle = `CI E2E edited ${token}`;
  await page.getByLabel('Discussion title').fill(editedTitle);
  await page.locator('textarea[name="content"]').fill('Updated content verifies discussion editing through the browser form.');
  await page.getByRole('button', { name: 'Save changes' }).click();
  await expect(page.getByRole('heading', { name: editedTitle })).toBeVisible();
  const editedSlug = new URL(page.url()).searchParams.get('slug');
  expect(editedSlug).not.toBe(slug);

  await page.goto('/');
  await page.getByRole('button', { name: /Write a new post/i }).click();
  await page.getByLabel('Discussion title').fill(`CI E2E deletion ${token}`);
  await page.getByLabel('Category').selectOption({ label: 'General' });
  await page.locator('textarea[name="content"]').fill('A temporary discussion used to verify soft deletion.');
  await page.getByRole('button', { name: /Publish discussion/ }).click();
  await page.getByRole('link', { name: 'Delete', exact: true }).click();
  await page.getByRole('button', { name: 'Remove discussion' }).click();
  await expect(page).toHaveURL(/\/discussions\.php$/);
  await expect(page.getByRole('link', { name: `CI E2E deletion ${token}` })).toHaveCount(0);

  await page.goto('/profile/edit.php');
  const editedName = `CI Profile ${token}`;
  await page.getByLabel('Full name').fill(editedName);
  await page.getByLabel('Short bio').fill('A profile updated by the Rivora browser suite.');
  await page.locator('input[name="avatar"]').setInputFiles(image);
  await page.getByRole('button', { name: 'Save profile' }).click();
  await expect(page.getByRole('heading', { name: editedName })).toBeVisible();
  await expect(page.locator('.profile-avatar img')).toHaveAttribute('src', /uploads\/avatars\//);

  await page.goto(`/discussions.php?q=${encodeURIComponent('CI E2E edited ' + token)}`);
  await expect(page.getByRole('heading', { name: 'Search results' })).toBeVisible();
  await expect(page.getByRole('link', { name: editedTitle })).toBeVisible();
  await page.locator('[data-category-filter]').selectOption({ label: 'General' });
  await expect(page).toHaveURL(/category=general/);
  await expect(page).toHaveURL(/q=/);
  for (const sort of ['latest', 'trending', 'popular', 'unanswered']) {
    await page.goto(`/discussions.php?sort=${sort}`);
    await expect(page.locator(`.filter-chip.is-current[href*="sort=${sort}"]`)).toBeVisible();
  }

  const secondContext = await browser.newContext();
  const secondPage = await secondContext.newPage();
  trackBrowserIssues(secondPage, issues);
  const secondPassword = `Rivora-${token}-Other!`;
  await register(secondPage, memberTwo.name, memberTwo.username, memberTwo.email, secondPassword);
  await secondPage.goto(`/thread.php?slug=${encodeURIComponent(editedSlug)}`);
  const actionToken = await secondPage.locator('#reply-form input[name="csrf_token"]').inputValue();
  const invalidVote = await secondPage.request.post(new URL('api/action.php', secondPage.url()).toString(), {
    form: { csrf_token: actionToken, action: 'vote', id: discussionId, vote: '0junk' }
  });
  expect(invalidVote.status()).toBe(422);
  await secondPage.locator('#reply-content').fill('A synthetic reply from the second browser member.');
  await secondPage.getByRole('button', { name: /Post reply/ }).click();
  await expect(secondPage.locator('.reply-content')).toContainText('A synthetic reply from the second browser member.');
  const replyCard = secondPage.locator('.reply-card').filter({
    hasText: 'A synthetic reply from the second browser member.'
  }).first();
  await replyCard.getByRole('link', { name: 'Edit' }).click();
  await secondPage.locator('textarea[name="content"]').fill('Edited synthetic member reply.');
  await secondPage.getByRole('button', { name: 'Save reply' }).click();
  await expect(secondPage.locator('.reply-content')).toContainText('Edited synthetic member reply.');

  const upvote = secondPage.locator('[data-action="vote"][data-vote="1"]');
  const downvote = secondPage.locator('[data-action="vote"][data-vote="-1"]');
  await upvote.click();
  await expect(secondPage.locator('.vote-total')).toHaveText('1');
  await upvote.click();
  await expect(secondPage.locator('.vote-total')).toHaveText('0');
  await upvote.click();
  await expect(secondPage.locator('.vote-total')).toHaveText('1');
  await downvote.click();
  await expect(secondPage.locator('.vote-total')).toHaveText('-1');
  await secondPage.locator('[data-action="bookmark"]').click();
  await expect(secondPage.locator('.bookmark-button span')).toHaveText('Saved');
  await secondPage.locator('[data-action="bookmark"]').click();
  await expect(secondPage.locator('.bookmark-button span')).toHaveText('Save');
  await secondPage.locator('[data-action="bookmark"]').click();
  await expect(secondPage.locator('.bookmark-button span')).toHaveText('Saved');

  await secondPage.locator('[data-report-discussion]').click();
  const reportDialog = secondPage.locator('#report-dialog');
  await expect(reportDialog).toBeVisible();
  await reportDialog.locator('select[name="reason"]').selectOption('other');
  await reportDialog.locator('textarea[name="description"]').fill('Synthetic CI report for moderation testing.');
  await reportDialog.getByRole('button', { name: 'Send report' }).click();
  await expect(reportDialog).not.toBeVisible();

  await page.goto(`/thread.php?slug=${encodeURIComponent(editedSlug)}`);
  const replyToButton = page.locator('[data-reply-to]').first();
  await replyToButton.click();
  await expect(page.locator('[data-reply-context]')).toContainText('Replying to');
  await page.locator('#reply-content').fill('A nested reply from the discussion owner.');
  await page.getByRole('button', { name: /Post reply/ }).click();
  await expect(page.locator('.reply-card.depth-1')).toContainText('A nested reply from the discussion owner.');

  await secondPage.goto('/profile/bookmarks.php');
  await expect(secondPage.getByRole('link', { name: editedTitle })).toBeVisible();
  await page.goto('/profile/notifications.php');
  await expect(page.getByText(`${memberTwo.name} replied to your discussion.`)).toBeVisible();

  await secondPage.goto(`/thread.php?slug=${encodeURIComponent(editedSlug)}`);
  const editedReplyCard = secondPage.locator('.reply-card').filter({ hasText: 'Edited synthetic member reply.' });
  secondPage.once('dialog', dialog => dialog.accept());
  await editedReplyCard.locator('form[data-confirm] button').click();
  await expect(secondPage.locator('.reply-content')).not.toContainText('Edited synthetic member reply.');
  await expect(secondPage.locator('.reply-content')).toContainText('A nested reply from the discussion owner.');
  await expect(secondPage.locator('.replies-section h2')).toHaveText('1 reply');

  const memberEditResponse = await secondPage.request.get(
    new URL(`/posts/edit.php?id=${discussionId}`, secondPage.url()).toString()
  );
  expect(memberEditResponse.status()).toBe(403);
  await secondPage.goto(`/thread.php?slug=${encodeURIComponent(editedSlug)}`);
  await expect(secondPage.locator('#reply-form')).toBeVisible();

  await logout(page);
  await page.goto('/auth/register.php');
  await page.getByLabel('Full name').fill(memberOne.name);
  await page.getByLabel('Username', { exact: false }).fill(memberOne.username);
  await page.getByLabel('Email').fill(memberOne.email);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByLabel('Confirm password').fill(password);
  await page.getByRole('button', { name: /Create account/ }).click();
  await expect(page.getByRole('alert')).toContainText('could not be created');
  await login(page, memberOne.username, 'Incorrect-password-for-CI');
  await expect(page.getByRole('alert')).toContainText('did not work');
  await login(page, memberOne.username, password);
  await expect(page.locator('.profile-menu')).toBeVisible();
  const forbiddenAdminResponse = await page.request.get(
    new URL('/admin/index.php', page.url()).toString()
  );
  expect(forbiddenAdminResponse.status()).toBe(403);
  expect(await forbiddenAdminResponse.text()).not.toContain('Admin dashboard');

  await logout(page);
  expect(adminPassword).toBeTruthy();
  await login(page, 'ci_admin', adminPassword);
  await page.goto('/admin/index.php');
  await expect(page.getByRole('heading', { name: 'Admin dashboard' })).toBeVisible();
  await page.goto(`/admin/users.php?q=${encodeURIComponent(memberTwo.username)}`);
  const userRow = page.locator('tr').filter({ hasText: memberTwo.username });
  await expect(userRow).toContainText('Active');
  page.once('dialog', dialog => dialog.accept());
  await userRow.getByRole('button', { name: 'Suspend' }).click();
  await expect(page.locator('tr').filter({ hasText: memberTwo.username })).toContainText('Suspended');
  page.once('dialog', dialog => dialog.accept());
  await page.locator('tr').filter({ hasText: memberTwo.username }).getByRole('button', { name: 'Reactivate' }).click();
  await expect(page.locator('tr').filter({ hasText: memberTwo.username })).toContainText('Active');

  await page.goto('/admin/categories.php');
  const categoryName = `CI category ${token}`;
  await page.getByLabel('Name').fill(categoryName);
  await page.getByLabel('Description').fill('A temporary CI category used by the isolated browser suite.');
  await page.getByRole('button', { name: 'Create category' }).click();
  const categoryRow = page.locator('tr').filter({ hasText: categoryName });
  await expect(categoryRow).toBeVisible();
  await categoryRow.getByRole('button', { name: 'Hide' }).click();
  await expect(page.locator('tr').filter({ hasText: categoryName }).getByRole('button', { name: 'Activate' })).toBeVisible();

  await page.goto('/admin/reports.php');
  const reportCard = page.locator('.report-card').filter({ hasText: editedTitle });
  await expect(reportCard).toBeVisible();
  await reportCard.getByRole('button', { name: 'Mark reviewed' }).click();
  await expect(page.locator('.report-card').filter({ hasText: editedTitle })).toContainText('Reviewed');

  await page.goto('/admin/moderation.php');
  const moderationRow = page.locator('tr').filter({ hasText: editedTitle });
  await moderationRow.getByRole('button', { name: 'Pin' }).click();
  await expect(page.locator('tr').filter({ hasText: editedTitle })).toContainText('pinned');
  await page.locator('tr').filter({ hasText: editedTitle }).getByRole('button', { name: 'Lock' }).click();
  await page.goto(`/thread.php?slug=${encodeURIComponent(editedSlug)}`);
  await expect(page.locator('.locked-note')).toBeVisible();
  await expect(page.locator('#reply-form')).toHaveCount(0);

  await page.goto(`/discussions.php?q=${encodeURIComponent('CI pagination demonstration')}`);
  await expect(page.locator('.pagination')).toContainText('Page 1 of 3');
  await page.getByRole('link', { name: 'Next →' }).click();
  await expect(page.locator('.pagination')).toContainText('Page 2 of 3');
  await page.getByRole('link', { name: 'Next →' }).click();
  await expect(page.locator('.pagination')).toContainText('Page 3 of 3');
  await page.getByRole('link', { name: '← Previous' }).click();
  await expect(page.locator('.pagination')).toContainText('Page 2 of 3');
  await page.goto(`/discussions.php?q=${encodeURIComponent('CI pagination demonstration')}&page=9999`);
  await expect(page.locator('.pagination')).toContainText('Page 3 of 3');
  await page.goto(`/discussions.php?q=${encodeURIComponent('CI pagination demonstration')}&category=general`);
  await expect(page.locator('.pagination')).toContainText('Page 1 of 2');
  await page.getByRole('link', { name: 'Next →' }).click();
  await expect(page.locator('.pagination')).toContainText('Page 2 of 2');
  await expect(page).toHaveURL(/category=general/);
  await expect(page).toHaveURL(/q=/);

  await expect(page.locator('.compose-fab')).toBeVisible();
  expect(issues).toEqual([]);
  await secondContext.close();
});

test('password recovery invalidates sessions created with the previous password', async ({ page, browser }) => {
  test.setTimeout(45_000);
  const issues = [];
  trackBrowserIssues(page, issues);
  const token = randomUUID().replaceAll('-', '').slice(0, 10);
  const username = `recover_${token}`;
  const email = `recover-${token}@example.invalid`;
  const oldPassword = `Rivora-${token}-Old!`;
  const newPassword = `Rivora-${token}-New!`;

  await register(page, `Recovery Member ${token}`, username, email, oldPassword);

  const previousSession = await browser.newContext();
  const previousPage = await previousSession.newPage();
  trackBrowserIssues(previousPage, issues);
  await login(previousPage, username, oldPassword);
  await expect(previousPage.locator('.profile-menu')).toBeVisible();

  await page.goto('/auth/forgot-password.php');
  await page.getByLabel('Email').fill(email);
  await page.getByRole('button', { name: 'Request reset link' }).click();
  await expect(page.getByRole('status')).toContainText('If an active account uses that email');
  const resetHref = await page.locator('.dev-reset a').getAttribute('href');
  if (!resetHref) {
    throw new Error('The local password recovery link was not generated.');
  }

  const resetUrl = new URL(resetHref, page.url());
  const resetToken = resetUrl.searchParams.get('token') || '';
  if (!/^[a-f0-9]{64}$/.test(resetToken)) {
    throw new Error('The local password recovery link did not contain a valid token.');
  }

  let resetStep = 'load the reset form';
  try {
    await page.goto(`${resetUrl.pathname}${resetUrl.search}`);
    resetStep = 'verify the generated link opens a password form';
    const resetPasswordField = page.locator('input[name="password"]');
    if (!(await resetPasswordField.isVisible())) {
      throw new Error('The generated reset link was rejected by the application.');
    }
    resetStep = 'fill the new password field';
    await page.getByLabel('New password', { exact: true }).fill(newPassword);
    resetStep = 'fill the confirmation field';
    await page.getByLabel('Confirm new password', { exact: true }).fill(newPassword);
    resetStep = 'submit the new password';
    await page.getByRole('button', { name: 'Save new password' }).click();
    resetStep = 'verify the sign-in redirect';
    await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
  } catch {
    throw new Error(`The password recovery browser journey failed during: ${resetStep}.`);
  }

  await previousPage.goto('/profile/edit.php');
  await expect(previousPage.getByRole('heading', { name: 'Sign in' })).toBeVisible();
  await login(page, username, oldPassword);
  await expect(page.getByRole('alert')).toContainText('did not work');
  await login(page, username, newPassword);
  await expect(page.locator('.profile-menu')).toBeVisible();
  expect(issues).toEqual([]);
  await previousSession.close();
});
