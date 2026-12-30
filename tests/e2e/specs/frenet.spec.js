const path = require('path');
const { test, expect } = require('@playwright/test');

const PACKAGE = path.resolve(process.env.FRENET_PACKAGE || 'frenet.ocmod.zip');
const PREVIOUS_PACKAGE = process.env.FRENET_PREVIOUS_PACKAGE ? path.resolve(process.env.FRENET_PREVIOUS_PACKAGE) : '';
const TOKEN = 'e2e-token';
const ORIGIN = '01310-100';
const PRODUCT_ID = 40;
const INSTALLER_ATTEMPTS = 3;
const INSTALLER_BUSY = /wait a few seconds/i;
const INSTALLER_BUSY_WAIT = 6000;
const ADDRESS = { address: 'Avenida Rio Branco, 1', city: 'Rio de Janeiro', postcode: '20040-020', zone: 'Rio de Janeiro' };
const CUSTOMER = { firstname: 'Cliente', lastname: 'Rastreio', email: 'rastreio@example.com', telephone: '21988887777', password: 'E2e-Rastreio-123' };
const AFFILIATE = 'E2EAFFILIATE';
const CODE = 'AA123456789BR';
const LINK = 'https://rastreio.frenet.com.br/COR/AA123456789BR';
const QUERY_LINK = 'https://rastreio.frenet.com.br/rastreio?codigo=AA123456789BR&transportadora=JAD';
const NEW_CODE = 'BB987654321BR';
const ORDER_SCRIPT = 'frenet-e2e-order.php';
const SIMULATOR_OFF = 'With the simulator disabled, the product page doesn\'t estimate shipping and shows nothing to the buyer. Shipping is still quoted in the cart and at checkout.';

const login = async (page) => {
	await page.goto('admin/', { waitUntil: 'networkidle' });
	await page.fill('input[name=username]', 'admin');
	await page.fill('input[name=password]', 'admin');
	await Promise.all([page.waitForURL(/user_token=/), page.click('button[type=submit]')]);

	return new URL(page.url()).searchParams.get('user_token');
};

const upload = async (page, token, file) => {
	for (let attempt = 1; attempt <= INSTALLER_ATTEMPTS; attempt++) {
		await page.goto(`admin/index.php?route=marketplace/installer&user_token=${token}`, { waitUntil: 'networkidle' });
		await page.click('#button-upload');
		await page.setInputFiles('#form-upload input[name=file]', file);
		await page.waitForFunction(() => /text-(success|danger)/.test((document.querySelector('#progress-text') || {}).innerHTML || ''), null, { timeout: 120000 });

		if (attempt === INSTALLER_ATTEMPTS || !(await page.locator('#progress-text .text-danger', { hasText: INSTALLER_BUSY }).count())) break;

		await page.waitForTimeout(INSTALLER_BUSY_WAIT);
	}

	await expect(page.locator('#progress-text .text-danger')).toHaveCount(0);
	await expect(page.locator('#progress-text .text-success')).toBeVisible();
};

const frenetRow = async (page, token) => {
	await page.goto(`admin/index.php?route=marketplace/extension&type=shipping&user_token=${token}`, { waitUntil: 'networkidle' });
	await page.waitForSelector('#extension table');

	return page.locator('#extension tr', { hasText: 'Frenet' });
};

const installShipping = async (page, token) => {
	const row = await frenetRow(page, token);

	await expect(row).toHaveCount(1);
	await Promise.all([page.waitForResponse(/extension\/extension\/shipping\/install/), row.locator('a.btn-success').click()]);
	await expect(page.locator('#extension tr', { hasText: 'Frenet' }).locator('a.btn-danger')).toBeVisible();
};

const openSettings = async (page, token) => {
	const row = await frenetRow(page, token);

	await Promise.all([page.waitForURL(/route=extension\/shipping\/frenet/), row.locator('a.btn-primary').click()]);
	await page.waitForLoadState('networkidle');
};

const saveSettings = async (page, token) => {
	await page.fill('#input-token', TOKEN);
	await page.fill('#input-postcode', ORIGIN);
	await page.selectOption('#input-status', '1');
	await Promise.all([page.waitForURL(/marketplace\/extension/), page.click('button[form=form-shipping]')]);
	await expect(page.locator('.alert-success')).toBeVisible();
	await page.goto(`admin/index.php?route=extension/shipping/frenet&user_token=${token}`, { waitUntil: 'networkidle' });
	await expect(page.locator('#input-postcode')).toHaveValue(ORIGIN);
	await expect(page.locator('#input-status')).toHaveValue('1');
	await expect(page.locator('#frenet-migrated')).toHaveCount(0);
};

const simulate = async (page) => {
	await page.goto(`index.php?route=product/product&product_id=${PRODUCT_ID}`, { waitUntil: 'networkidle' });
	await page.fill('#input-frenet-postcode', ADDRESS.postcode);
	await page.click('#button-frenet-simulator');

	const rows = page.locator('#frenet-simulator-result tr');

	await expect(rows).toHaveCount(2);
	await expect(rows.nth(0)).toContainText('PAC');
	await expect(rows.nth(1)).toContainText('SEDEX');
};

const turnOffSimulator = async (page, token, testInfo) => {
	const shop = await page.context().newPage();

	await shop.goto(`index.php?route=product/product&product_id=${PRODUCT_ID}`, { waitUntil: 'networkidle' });
	await expect(shop.locator('#input-frenet-postcode')).toBeVisible();
	await page.goto(`admin/index.php?route=extension/shipping/frenet&user_token=${token}`, { waitUntil: 'networkidle' });
	await expect(page.locator('#frenet-simulator-off')).toBeHidden();
	await page.selectOption('#input-simulator', '0');
	await expect(page.locator('#frenet-simulator-off')).toBeVisible();
	await expect(page.locator('#frenet-simulator-off')).toContainText(SIMULATOR_OFF);
	await page.selectOption('#input-simulator', '1');
	await expect(page.locator('#frenet-simulator-off')).toBeHidden();
	await page.selectOption('#input-simulator', '0');
	await Promise.all([page.waitForURL(/marketplace\/extension/), page.click('button[form=form-shipping]')]);
	await expect(page.locator('.alert-success')).toBeVisible();
	await page.goto(`admin/index.php?route=extension/shipping/frenet&user_token=${token}`, { waitUntil: 'networkidle' });
	await expect(page.locator('#frenet-simulator-off')).toBeVisible();
	await page.screenshot({ path: testInfo.outputPath('simulator-off-settings.png'), fullPage: true });
	await shop.fill('#input-frenet-postcode', ADDRESS.postcode);

	const answered = shop.waitForResponse((response) => response.url().includes('extension/shipping/frenet/quote'));

	await shop.click('#button-frenet-simulator');
	expect(await (await answered).json()).toEqual({ disabled: true });
	await expect(shop.locator('#frenet-simulator')).toHaveCount(0);
	await shop.screenshot({ path: testInfo.outputPath('simulator-off.png'), fullPage: true });
	await shop.reload({ waitUntil: 'networkidle' });
	await expect(shop.locator('#frenet-simulator')).toHaveCount(0);
	await shop.close();
};

const fillAddress = async (page) => {
	await page.fill('#input-payment-address-1', ADDRESS.address);
	await page.fill('#input-payment-city', ADDRESS.city);
	await page.fill('#input-payment-postcode', ADDRESS.postcode);
	await page.selectOption('#input-payment-country', { label: 'Brazil' });
	await page.waitForFunction(() => document.querySelectorAll('#input-payment-zone option').length > 2);

	for (let attempt = 0; attempt < 5; attempt++) {
		await page.selectOption('#input-payment-zone', { label: ADDRESS.zone });
		await page.waitForLoadState('networkidle');

		if (await page.inputValue('#input-payment-zone')) break;
	}
};

const order = async (page, testInfo) => {
	await page.request.post('index.php?route=checkout/cart/add', { form: { product_id: String(PRODUCT_ID), quantity: '1' } });
	await page.goto('index.php?route=checkout/checkout', { waitUntil: 'networkidle' });
	await page.locator('#collapse-checkout-option input[value=guest]').check();
	await page.click('#button-account');
	await page.waitForSelector('#input-payment-firstname', { state: 'visible' });
	await page.fill('#input-payment-firstname', 'Teste');
	await page.fill('#input-payment-lastname', 'Frenet');
	await page.fill('#input-payment-email', 'e2e@example.com');
	await page.fill('#input-payment-telephone', '21999999999');
	await fillAddress(page);
	await page.click('#button-guest');

	return confirmOrder(page, testInfo, 'checkout-shipping.png');
};

const confirmOrder = async (page, testInfo, screenshot) => {
	const rates = page.locator('#collapse-shipping-method input[value^="frenet."]');

	await expect(rates).toHaveCount(2, { timeout: 90000 });
	await rates.first().check();

	const title = (await rates.first().locator('xpath=..').innerText()).replace(/\s+/g, ' ').trim().replace(/\s*-\s*[^-]*$/, '');

	await page.screenshot({ path: testInfo.outputPath(screenshot), fullPage: true });
	await page.click('#button-shipping-method');
	await page.locator('#collapse-payment-method input[value=cod]').check();

	const agree = page.locator('#collapse-payment-method input[name=agree]');

	if (await agree.count()) await agree.check();
	await page.click('#button-payment-method');
	await expect(page.locator('#collapse-checkout-confirm')).toContainText(title);
	await Promise.all([page.waitForURL(/checkout\/success/, { timeout: 60000 }), page.click('#button-confirm')]);

	return title;
};

const register = async (shop) => {
	await shop.goto('index.php?route=account/register', { waitUntil: 'networkidle' });
	await shop.fill('#input-firstname', CUSTOMER.firstname);
	await shop.fill('#input-lastname', CUSTOMER.lastname);
	await shop.fill('#input-email', CUSTOMER.email);
	await shop.fill('#input-telephone', CUSTOMER.telephone);
	await shop.fill('#input-password', CUSTOMER.password);
	await shop.fill('#input-confirm', CUSTOMER.password);

	const agree = shop.locator('input[name=agree]');

	if (await agree.count()) await agree.check();
	await Promise.all([shop.waitForURL(/account\/success/), shop.click('#content form input[type=submit]')]);
};

const orderAsCustomer = async (shop, testInfo) => {
	await shop.context().addCookies([{ name: 'tracking', value: AFFILIATE, url: testInfo.project.use.baseURL }]);
	await shop.request.post('index.php?route=checkout/cart/add', { form: { product_id: String(PRODUCT_ID), quantity: '1' } });
	await shop.goto('index.php?route=checkout/checkout', { waitUntil: 'networkidle' });
	await shop.waitForSelector('#input-payment-firstname', { state: 'visible' });
	await shop.fill('#input-payment-firstname', CUSTOMER.firstname);
	await shop.fill('#input-payment-lastname', CUSTOMER.lastname);
	await fillAddress(shop);
	await shop.click('#button-payment-address');
	await shop.waitForSelector('#button-shipping-address', { state: 'visible' });
	await shop.click('#button-shipping-address');
	await confirmOrder(shop, testInfo, 'checkout-customer.png');

	const found = await (await shop.request.get(`${ORDER_SCRIPT}?action=find&email=${encodeURIComponent(CUSTOMER.email)}`)).json();

	expect(found.order_id).toBeGreaterThan(1);

	return found.order_id;
};

const orderData = async (page, app, orderId) => (await page.request.get(`${ORDER_SCRIPT}?app=${app}&order_id=${orderId}`)).json();

const openAdminOrder = async (page, token, orderId) => {
	await page.goto(`admin/index.php?route=sale/order/info&order_id=${orderId}&user_token=${token}`, { waitUntil: 'networkidle' });
	await expect(page.locator('#frenet-tracking')).toBeVisible();
	await expect(page.locator('#frenet-tracking-help')).toBeVisible();
};

const saveTracking = async (page, code, url, notify = false) => {
	const panel = page.locator('#frenet-tracking');
	const history = [];
	const listener = (request) => {
		if (request.url().includes('route=api/order/history')) history.push(new URLSearchParams(request.postData() || ''));
	};

	await panel.locator('#input-frenet-tracking-code').fill(code);
	await panel.locator('#input-frenet-tracking-url').fill(url);
	await panel.locator('#input-frenet-tracking-notify').setChecked(notify);
	page.on('request', listener);
	await panel.locator('#button-frenet-tracking').click();
	await expect(panel.locator('.alert-dismissible')).toHaveCount(1);
	page.off('request', listener);

	for (const params of history) expect(params.get('override'), 'history skips the anti-fraud check').toBe('1');

	return panel.locator('.alert-dismissible');
};

const expectTracking = async (page, orderId, code, url) => {
	for (const app of ['admin', 'catalog']) {
		const data = await orderData(page, app, orderId);

		if (code === null) {
			expect(data.keys, `${app} getOrder() without tracking`).toEqual([]);
		} else {
			expect(data.order.frenet_tracking_code, `${app} getOrder() code`).toBe(code);
			expect(data.order.frenet_tracking_url, `${app} getOrder() link`).toBe(url);
		}

		expect(data.affiliate_tracking, 'order.tracking of the affiliate').toBe(AFFILIATE);
	}
};

const expectAccountTracking = async (shop, orderId, code, url) => {
	await shop.goto(`index.php?route=account/order/info&order_id=${orderId}`, { waitUntil: 'networkidle' });

	if (code === null) {
		await expect(shop.locator('#frenet-tracking')).toHaveCount(0);

		return;
	}

	await expect(shop.locator('#frenet-tracking-code')).toHaveText(code);

	if (url) {
		await expect(shop.locator('#frenet-tracking-url')).toHaveAttribute('href', url);
	} else {
		await expect(shop.locator('#frenet-tracking-url')).toHaveCount(0);
	}
};

const tracking = async (page, browser, token, testInfo) => {
	const context = await browser.newContext({ baseURL: testInfo.project.use.baseURL });
	const shop = await context.newPage();

	await context.addCookies([{ name: 'language', value: 'en-gb', url: testInfo.project.use.baseURL }]);
	await register(shop);

	const orderId = await orderAsCustomer(shop, testInfo);
	const statusId = (await orderData(page, 'admin', orderId)).order.order_status_id;

	await page.request.get(`${ORDER_SCRIPT}?action=allow_api_ip`);
	await openAdminOrder(page, token, orderId);
	await page.locator('#frenet-tracking').screenshot({ path: testInfo.outputPath('tracking-empty.png') });

	await test.step('Scenario 4: a link without a code or without https:// is refused and nothing is saved', async () => {
		await expect(await saveTracking(page, '', LINK)).toHaveClass(/alert-danger/);
		await expect(page.locator('#frenet-tracking .text-danger')).toHaveText('Enter the tracking code to save the link.');
		await expect(await saveTracking(page, CODE, 'http://rastreio.frenet.com.br/AA123456789BR')).toHaveClass(/alert-danger/);
		await expect(page.locator('#frenet-tracking .text-danger')).toContainText('https://');
		await expect(await saveTracking(page, 'AA 123', '')).toHaveClass(/alert-danger/);
		await page.screenshot({ path: testInfo.outputPath('tracking-errors.png'), fullPage: true });
		await expectTracking(page, orderId, null);
	});

	await test.step('Scenarios 1, 2, 6 and 8: the code and the link are saved, notified in the history and added to getOrder()', async () => {
		await expect(await saveTracking(page, CODE, LINK, true)).toHaveClass(/alert-success/);
		await expect(page.locator('#history')).toContainText(`Frenet tracking code: ${CODE}`);
		await page.screenshot({ path: testInfo.outputPath('tracking-saved.png'), fullPage: true });
		await expectTracking(page, orderId, CODE, LINK);

		const history = (await orderData(page, 'admin', orderId)).last_history;

		expect(history.notify).toBe('1');
		expect(history.order_status_id).toBe(statusId);
		expect(history.comment).toBe(`Frenet tracking code: ${CODE}\nTracking link: ${LINK}`);
	});

	await test.step('Scenario 5: the customer sees the code and the link in My account', async () => {
		await expectAccountTracking(shop, orderId, CODE, LINK);
		await shop.screenshot({ path: testInfo.outputPath('tracking-account.png'), fullPage: true });
	});

	await test.step('A link with a query keeps its ampersands in getOrder(), the history, My account and a second save', async () => {
		await expect(await saveTracking(page, CODE, QUERY_LINK)).toHaveClass(/alert-success/);
		await expect(page.locator('#history')).toContainText(`Tracking link: ${QUERY_LINK}`);
		expect((await orderData(page, 'admin', orderId)).last_history.comment, 'the history and its e-mail keep the ampersand').toBe(`Frenet tracking code: ${CODE}\nTracking link: ${QUERY_LINK}`);
		await expectTracking(page, orderId, CODE, QUERY_LINK);
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-url')).toHaveValue(QUERY_LINK);
		await expect(await saveTracking(page, CODE, QUERY_LINK)).toHaveClass(/alert-success/);
		await expectTracking(page, orderId, CODE, QUERY_LINK);
		await expectAccountTracking(shop, orderId, CODE, QUERY_LINK);
		await expect(await saveTracking(page, CODE, LINK)).toHaveClass(/alert-success/);
	});

	await test.step('Scenarios 3 and 7: changing to a code without a link empties the link', async () => {
		await expect(await saveTracking(page, NEW_CODE, '')).toHaveClass(/alert-success/);
		await expectTracking(page, orderId, NEW_CODE, '');
		expect((await orderData(page, 'admin', orderId)).last_history.notify).toBe('0');
		await expectAccountTracking(shop, orderId, NEW_CODE, '');
	});

	await test.step('Scenario 7: clearing the code removes the code and the link', async () => {
		await expect(await saveTracking(page, '', '')).toHaveClass(/alert-success/);
		await expectTracking(page, orderId, null);
		await expect(page.locator('#history')).toContainText('Frenet tracking code removed.');
		await expectAccountTracking(shop, orderId, null);
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-code')).toHaveValue('');
		await expect(await saveTracking(page, CODE, LINK)).toHaveClass(/alert-success/);
	});

	await test.step('A history the API refuses keeps the saved code and warns', async () => {
		await page.request.get(`${ORDER_SCRIPT}?action=deny_api_ip`);

		const alert = await saveTracking(page, NEW_CODE, '');

		await expect(alert).toHaveClass(/alert-warning/);
		await expect(alert).toContainText('The tracking was saved, but the order history was not added');
		await expectTracking(page, orderId, NEW_CODE, '');
		expect((await orderData(page, 'admin', orderId)).last_history.comment).not.toContain(NEW_CODE);
		await page.request.get(`${ORDER_SCRIPT}?action=allow_api_ip`);
	});

	await test.step('An active anti-fraud extension does not change the status of a processing order', async () => {
		const fraud = await (await page.request.get(`${ORDER_SCRIPT}?action=fraud&order_id=${orderId}`)).json();

		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, CODE, LINK)).toHaveClass(/alert-success/);

		const data = await orderData(page, 'admin', orderId);

		expect(data.order.order_status_id).toBe(String(fraud.processing));
		expect(data.last_history.order_status_id).toBe(String(fraud.processing));
		expect(data.last_history.comment).toContain(CODE);
	});

	await test.step('Only users who can modify orders save the tracking, even without access to the Frenet extension', async () => {
		for (const [name, modify] of [['e2e-orders', 1], ['e2e-viewer', 0]]) {
			await page.request.get(`${ORDER_SCRIPT}?action=user&name=${name}&modify=${modify}`);

			const staffContext = await browser.newContext({ baseURL: testInfo.project.use.baseURL });
			const staff = await staffContext.newPage();

			await staffContext.addCookies([{ name: 'language', value: 'en-gb', url: testInfo.project.use.baseURL }]);
			await staff.goto('admin/', { waitUntil: 'networkidle' });
			await staff.fill('input[name=username]', name);
			await staff.fill('input[name=password]', name);
			await Promise.all([staff.waitForURL(/user_token=/), staff.click('button[type=submit]')]);

			const staffToken = new URL(staff.url()).searchParams.get('user_token');

			await openAdminOrder(staff, staffToken, orderId);

			if (modify) {
				await expect(await saveTracking(staff, NEW_CODE, LINK)).toHaveClass(/alert-success/);
				await expectTracking(page, orderId, NEW_CODE, LINK);
			} else {
				await expect(staff.locator('#input-frenet-tracking-code')).toHaveAttribute('readonly', 'readonly');
				await expect(staff.locator('#button-frenet-tracking')).toHaveCount(0);
				await staff.locator('#frenet-tracking').screenshot({ path: testInfo.outputPath('tracking-viewer.png') });

				const refused = await staff.request.post(`admin/index.php?route=sale/order/frenet_tracking&user_token=${staffToken}&order_id=${orderId}`, { form: { frenet_tracking_code: 'VIEWER1' } });

				expect((await refused.json()).error.warning).toBe('Warning: you do not have permission to modify orders.');
				await expectTracking(page, orderId, NEW_CODE, LINK);
			}

			await staffContext.close();
		}

		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, CODE, LINK)).toHaveClass(/alert-success/);
	});

	await test.step('An order without shipping hides the panel, unless it still has a code to remove', async () => {
		const shipping = (await orderData(page, 'admin', orderId)).order;
		const setShipping = (method, code) => page.request.get(`${ORDER_SCRIPT}?action=shipping&order_id=${orderId}&method=${encodeURIComponent(method)}&code=${encodeURIComponent(code)}`);

		await setShipping('', '');
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-code')).toHaveValue(CODE);
		await expect(await saveTracking(page, '', '')).toHaveClass(/alert-success/);
		await page.goto(`admin/index.php?route=sale/order/info&order_id=${orderId}&user_token=${token}`, { waitUntil: 'networkidle' });
		await expect(page.locator('#history')).toContainText('Frenet tracking code removed.');
		await expect(page.locator('#frenet-tracking')).toHaveCount(0);
		await setShipping(shipping.shipping_method, shipping.shipping_code);
		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, CODE, LINK)).toHaveClass(/alert-success/);
	});

	await test.step('Scenario 9: uploading the package again keeps the saved code, uninstalling removes the table', async () => {
		await upload(page, token, PACKAGE);
		await openSettings(page, token);
		await openAdminOrder(page, token, orderId);
		await expect(page.locator('#input-frenet-tracking-code')).toHaveValue(CODE);
		await expect(page.locator('#input-frenet-tracking-url')).toHaveValue(LINK);
		await expectTracking(page, orderId, CODE, LINK);

		const row = await frenetRow(page, token);

		page.once('dialog', (dialog) => dialog.accept());
		await Promise.all([page.waitForResponse(/extension\/extension\/shipping\/uninstall/), row.locator('a.btn-danger').click()]);
		await expect(page.locator('#extension tr', { hasText: 'Frenet' }).locator('a.btn-success')).toBeVisible();

		const data = await orderData(page, 'admin', orderId);

		expect(data.table).toBe(false);
		expect(data.tracking_events).toBe(0);
		expect(data.keys).toEqual([]);
		await page.goto(`admin/index.php?route=sale/order/info&order_id=${orderId}&user_token=${token}`, { waitUntil: 'networkidle' });
		await expect(page.locator('#frenet-tracking')).toHaveCount(0);
		await installShipping(page, token);
		expect((await orderData(page, 'admin', orderId)).table).toBe(true);
	});

	await test.step('Deleting the order removes its tracking', async () => {
		await openAdminOrder(page, token, orderId);
		await expect(await saveTracking(page, CODE, LINK)).toHaveClass(/alert-success/);
		expect((await orderData(page, 'admin', orderId)).row).toBe(true);
		await page.goto(`admin/index.php?route=sale/order&user_token=${token}`, { waitUntil: 'networkidle' });

		const deleteUrl = (await page.content()).match(/'([^']*index\.php\?route=api\/order\/delete&api_token=[^&']+&store_id=\d*)&order_id=/)[1];
		const deleted = await page.request.get(`${deleteUrl.replace(/&amp;/g, '&')}&order_id=${orderId}`);

		expect((await deleted.json()).success).toBeTruthy();

		const data = await orderData(page, 'admin', orderId);

		expect(data.row).toBe(false);
		expect(data.order).toBeFalsy();
	});

	await context.close();
};

const trackingAfterUpgrade = async (page, token, testInfo) => {
	await page.request.get(`${ORDER_SCRIPT}?action=allow_api_ip`);
	await openAdminOrder(page, token, 1);
	await expect(await saveTracking(page, CODE, LINK)).toHaveClass(/alert-success/);
	await expect(page.locator('#history')).toContainText(`Frenet tracking code: ${CODE}`);
	await page.screenshot({ path: testInfo.outputPath('tracking-upgrade.png'), fullPage: true });

	const data = await orderData(page, 'catalog', 1);

	expect(data.order.frenet_tracking_code).toBe(CODE);
	expect(data.order.frenet_tracking_url).toBe(LINK);
	expect(data.table).toBe(true);
	expect(data.tracking_events).toBe(7);
};

const checkOrder = async (page, token, title, testInfo) => {
	await page.goto(`admin/index.php?route=sale/order/info&order_id=1&user_token=${token}`, { waitUntil: 'networkidle' });
	await expect(page.locator('body')).toContainText(title);
	await page.screenshot({ path: testInfo.outputPath('admin-order.png'), fullPage: true });
};

const watch = async (page, testInfo) => {
	const errors = [];

	await page.context().addCookies([{ name: 'language', value: 'en-gb', url: testInfo.project.use.baseURL }]);

	page.on('pageerror', (error) => errors.push(`js: ${error.message}`));
	page.on('response', (response) => {
		if (response.status() >= 500) errors.push(`${response.status()} ${response.url()}`);
	});

	return errors;
};

test('installs the package, quotes on the product page and at checkout, and places an order with Frenet shipping', async ({ page, browser }, testInfo) => {
	test.skip(PREVIOUS_PACKAGE !== '', 'upgrade run');

	const errors = await watch(page, testInfo);
	const token = await login(page);
	let title = '';

	await test.step('Extensions > Installer uploads frenet.ocmod.zip', () => upload(page, token, PACKAGE));
	await test.step('Extensions > Extensions > Shipping installs Frenet', () => installShipping(page, token));
	await test.step('Frenet settings save the token, origin postcode and status', async () => {
		await openSettings(page, token);
		await saveSettings(page, token);
	});
	await test.step('Product page simulator lists the Frenet services', () => simulate(page));
	await test.step('Guest checkout quotes Frenet and places the order', async () => {
		title = await order(page, testInfo);
	});
	await test.step('The order keeps the Frenet shipping', () => checkOrder(page, token, title, testInfo));
	await test.step('Turning the simulator off warns in the settings and hides it, with no message, from a product page already open', () => turnOffSimulator(page, token, testInfo));
	await test.step('The order screen saves the Frenet tracking code and link, and getOrder() and My account show them', () => tracking(page, browser, token, testInfo));

	expect(errors).toEqual([]);
});

test('upgrades the published module with key and password, saves the token, quotes and places an order with Frenet shipping', async ({ page }, testInfo) => {
	test.skip(PREVIOUS_PACKAGE === '', 'install run');

	const errors = await watch(page, testInfo);
	const token = await login(page);
	let title = '';

	await test.step('The published module is installed with key and password', async () => {
		await upload(page, token, PREVIOUS_PACKAGE);
		await installShipping(page, token);
		await openSettings(page, token);
		await page.fill('#input-contrato-codigo', 'e2e-key');
		await page.fill('#input-contrato-senha', 'e2e-password');
		await page.fill('#input-postcode', '01310100');
		await page.selectOption('#input-status', '1');
		await Promise.all([page.waitForURL(/marketplace\/extension/), page.click('button[form=form-frenet]')]);
		await expect(page.locator('.alert-success')).toBeVisible();
	});
	await test.step('Extensions > Installer uploads frenet.ocmod.zip over it', () => upload(page, token, PACKAGE));
	await test.step('Frenet settings warn that key and password were removed and save the token', async () => {
		await openSettings(page, token);
		await expect(page.locator('#frenet-migrated')).toBeVisible();
		await expect(page.locator('#input-token')).toHaveValue('');
		await page.screenshot({ path: testInfo.outputPath('admin-migrated.png'), fullPage: true });
		await saveSettings(page, token);
	});
	await test.step('Product page simulator lists the Frenet services', () => simulate(page));
	await test.step('Guest checkout quotes Frenet and places the order', async () => {
		title = await order(page, testInfo);
	});
	await test.step('The order keeps the Frenet shipping', () => checkOrder(page, token, title, testInfo));
	await test.step('The upgraded store saves the Frenet tracking code on the order screen', () => trackingAfterUpgrade(page, token, testInfo));

	expect(errors).toEqual([]);
});
