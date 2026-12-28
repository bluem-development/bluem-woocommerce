.DEFAULT_GOAL := help

-include build.env

PLUGIN_VERSION ?= $(NEW_TAG)
ACCEPTANCE_URL ?= http://localhost:8000
WP_ADMIN_USER ?= wordpress
WP_ADMIN_PASSWORD ?= wordpress
WP_ADMIN_EMAIL ?= wordpress@example.com

plugin_version:
	echo "Version is $(PLUGIN_VERSION)"

.PHONY: help
help:
	@printf '\nTo run a task: make <task_name>\n'
	@printf '\nExamples:\n'
	@printf '\- make install\n'
	@printf '\- make test\n'
	@printf '\- make unit_test\n'
	@printf '\- make acceptance_test\n'
	@printf '\- make acceptance_translation_test\n'
	@printf '\- make acceptance_smoke_test\n'
	@printf '\- make acceptance_settings_test\n'
	@printf '\- make acceptance_checkout_test\n'
	@printf '\- make acceptance_e2e_test\n'
	@printf '\- make acceptance_permalink_test\n'
	@printf '\- make acceptance_browser_test\n'
	@printf '\- make integration_test\n'
	@printf '\- make add_git_hooks\n'

.PHONY: install
install:
	composer install

.PHONY: translations
translations:
	wp i18n make-pot . languages/bluem.pot --skip-js --domain=bluem --exclude="svn-directory,build,docker,vendor,scripts"
	msgmerge --update --no-fuzzy-matching --backup=none languages/bluem-nl_NL.po languages/bluem.pot
	msgmerge --update --no-fuzzy-matching --backup=none languages/bluem-en_US.po languages/bluem.pot
	msgfmt --check languages/bluem-nl_NL.po -o languages/bluem-nl_NL.mo
	msgfmt --check languages/bluem-en_US.po -o languages/bluem-en_US.mo

.PHONY: lint
lint:
	echo "Ensure that you ran composer install in the tools/php-cs-fixer folder first, otherwise the php-cs-fixer will not be available."
	./tools/php-cs-fixer/vendor/bin/php-cs-fixer check

.PHONY: lint_fix
lint_fix:
	echo "Ensure that you ran composer install in the tools/php-cs-fixer folder first, otherwise the php-cs-fixer will not be available."
	./tools/php-cs-fixer/vendor/bin/php-cs-fixer fix

.PHONY: test
test:
	make unit_test;
	make acceptance_test;

.PHONY: unit_test
unit_test:
	@printf 'Unit tests:\n';
	./vendor/bin/phpunit

.PHONY: acceptance_test
acceptance_test: acceptance_prepare
	@printf 'Acceptance tests:\n';
	php vendor/bin/codecept run --steps

.PHONY: acceptance_prepare
acceptance_prepare: copy-to-docker
	@printf 'Starting Docker WordPress test site:\n';
	docker compose up -d db wordpress mock-bluem
	WP_ACCEPTANCE_URL="$(ACCEPTANCE_URL)" \
	WP_ACCEPTANCE_ADMIN_USER="$(WP_ADMIN_USER)" \
	WP_ACCEPTANCE_ADMIN_PASSWORD="$(WP_ADMIN_PASSWORD)" \
	WP_ACCEPTANCE_ADMIN_EMAIL="$(WP_ADMIN_EMAIL)" \
	bash ./scripts/acceptance-prepare.sh

.PHONY: acceptance_translation_test
acceptance_translation_test: acceptance_prepare
	@printf 'Translation integration tests:\n';
	docker compose run --rm wpcli eval-file /opt/bluem-scripts/acceptance-test-translations.php --allow-root

.PHONY: acceptance_check_site
acceptance_check_site:
	@printf 'Checking WordPress at $(ACCEPTANCE_URL)...\n';
	@curl --silent --show-error --fail --location --max-time 5 "$(ACCEPTANCE_URL)/wp-login.php" > /dev/null || { \
		printf 'WordPress is not reachable at $(ACCEPTANCE_URL). Start and prepare the local Docker site before running acceptance tests.\n'; \
		exit 1; \
	}

.PHONY: acceptance_smoke_test
acceptance_smoke_test: acceptance_prepare
	@printf 'Acceptance smoke tests:\n';
	php vendor/bin/codecept run Acceptance --group smoke --steps

.PHONY: acceptance_settings_test
acceptance_settings_test: acceptance_prepare
	@printf 'Settings-flow acceptance tests:\n';
	php vendor/bin/codecept run Acceptance --group settings --steps

.PHONY: acceptance_checkout_prepare
acceptance_checkout_prepare: acceptance_prepare
	@printf 'Installing and preparing WooCommerce for checkout tests:\n';
	bash ./scripts/acceptance-prepare-woocommerce.sh

.PHONY: acceptance_checkout_test
acceptance_checkout_test: acceptance_checkout_prepare
	@printf 'Gateway registration and checkout acceptance tests:\n';
	docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-gateways.php
	docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-permalink-routing.php
	php vendor/bin/codecept run Acceptance --group checkout --steps

.PHONY: acceptance_permalink_test
acceptance_permalink_test: acceptance_checkout_prepare
	@printf 'Permalink-independent callback acceptance tests:\n';
	docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-permalink-routing.php

.PHONY: playwright_install
playwright_install:
	npm install --no-audit --no-fund
	npx playwright install chromium

.PHONY: acceptance_browser_run
acceptance_browser_run:
	@order_id=$$(docker compose run --rm wpcli --allow-root option get bluem_acceptance_fixture_order_id); \
		request_id=$$(docker compose run --rm wpcli --allow-root option get bluem_acceptance_fixture_request_id); \
		export WP_ACCEPTANCE_FIXTURE_ORDER_ID=$$order_id; \
		export WP_ACCEPTANCE_FIXTURE_REQUEST_ID=$$request_id; \
		npm run test:e2e

.PHONY: acceptance_browser_test
acceptance_browser_test: acceptance_checkout_prepare playwright_install
	@printf 'Playwright browser tests:\n';
	@$(MAKE) --no-print-directory acceptance_browser_run

.PHONY: acceptance_e2e_test
acceptance_e2e_test: playwright_install
	@printf 'Broad isolated WordPress/WooCommerce end-to-end flow:\n';
	@export BLUEM_ACCEPTANCE_MOCK_URL=http://mock-bluem:8080/; \
		$(MAKE) acceptance_checkout_prepare
	@export BLUEM_ACCEPTANCE_MOCK_URL=http://mock-bluem:8080/; \
		docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-translations.php
	@export BLUEM_ACCEPTANCE_MOCK_URL=http://mock-bluem:8080/; \
		php vendor/bin/codecept run Acceptance --steps
	@export BLUEM_ACCEPTANCE_MOCK_URL=http://mock-bluem:8080/; \
		docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-request-flow.php
	@export BLUEM_ACCEPTANCE_MOCK_URL=http://mock-bluem:8080/; \
		docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-in-progress-flow.php && \
		docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-prepare-fixtures.php
	@export BLUEM_ACCEPTANCE_MOCK_URL=http://mock-bluem:8080/; \
		docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-prepare-advanced-fixtures.php && \
		docker compose run --rm wpcli --allow-root rewrite flush --hard && \
		docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-mandate-empty-response.php && \
		docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-mandate-flow.php && \
		docker compose run --rm wpcli --allow-root eval-file /opt/bluem-scripts/acceptance-test-identity-flow.php
	@export BLUEM_ACCEPTANCE_MOCK_URL=http://mock-bluem:8080/; \
		$(MAKE) --no-print-directory acceptance_browser_run

.PHONY: integration_test
integration_test:
	@printf 'HPOS/order-storage integration tests:\n';
	bash ./scripts/run-hpos-integration-test.sh

.PHONY: wordpress_7_2_compatibility_test
wordpress_7_2_compatibility_test: export WORDPRESS_IMAGE = wordpress:7.2.0-php8.4-apache
wordpress_7_2_compatibility_test:
	@printf 'WordPress 7.2 compatibility checks:\n';
	$(MAKE) acceptance_smoke_test
	test "$$(docker compose run --rm wpcli --allow-root core version)" = "7.2"
	$(MAKE) acceptance_settings_test
	$(MAKE) acceptance_checkout_test
	$(MAKE) integration_test

.PHONY: add_git_hooks
add_git_hooks:
	sh ./scripts/add-git-hooks.sh

# Releasing a new version of a WordPress plugin

# https://developer.wordpress.org/plugins/wordpress-org/how-to-use-subversion/#starting-a-new-plugin

# ensure svn is installed
# with brew install svn

# Makefile for releasing a new version of a WordPress plugin

PLUGIN_SLUG = bluem
SVN_URL = https://plugins.svn.wordpress.org/$(PLUGIN_SLUG)
SVN_DIR = svn-directory
CURRENT_DIR = $(shell pwd)
BUILD_DIR = $(CURRENT_DIR)/build

EMAIL = pluginsupport@bluem.nl

# Colors for terminal output
RED = \033[0;31m
GREEN = \033[0;32m
BLUE   => \033[34m
NC = \033[0m # No Color


.PHONY: prepare-release
prepare-release: check-tag confirm svn-check repo-check pre-deployment add-tag update-trunk
# send-email

PLUGIN_VERSION ?= $(NEW_TAG)

check-tag:
	@if [ -z "$(PLUGIN_VERSION)" ]; then \
		echo "$(RED)PLUGIN_VERSION is not set. Use make release NEW_TAG=x.y.z to specify the tag explicitly$(NC)"; \
		exit 1; \
	else \
		  echo "Tag set to $(PLUGIN_VERSION)"; \
	fi

confirm:
	@echo "$(BLUE)You are about to release a new version, namely \"$(PLUGIN_VERSION)\". Are you sure? [Y/n]$(NC)" && read ans && [ $${ans:-Y} = Y ]

get-fresh-svn:
	svn checkout $(SVN_URL) svn-directory
	# https://plugins.svn.wordpress.org/bluem

svn-check:
	@echo "$(BLUE)Checking SVN availability...$(NC)"
	@svn --version > /dev/null 2>&1 || (echo "$(RED)SVN not available. Please install SVN.$(NC)" && exit 1)

repo-check:
	@echo "$(BLUE)Checking SVN repository availability...$(NC)"
	@svn info $(SVN_URL) > /dev/null 2>&1 || (echo "$(RED)Cannot access SVN repository. Check network or URL.$(NC)" && exit 1)

pre-deployment:
	#make run-phpcbf
	@echo "$(BLUE)Preparing build directory...$(NC)"
	if [ -d "$(BUILD_DIR)" ]; then \
        if [ "$(BUILD_DIR)" != "/" ]; then \
            find "$(BUILD_DIR)" -mindepth 1 -maxdepth 1 -exec rm -rf {} +; \
        fi \
    else \
        mkdir -p "$(BUILD_DIR)"; \
    fi
	@rsync -av --exclude-from='.svnignore' $(CURRENT_DIR)/ $(BUILD_DIR)/
	@echo "$(BLUE)Installing Composer dependencies in build directory...$(NC)"
	@cd $(BUILD_DIR) && composer install --no-dev --optimize-autoloader --prefer-dist --no-interaction || { echo "$(RED)Composer install failed!$(NC)"; exit 1; }
	@cd $(BUILD_DIR) && composer clear-cache
	@echo "$(BLUE)Removing unnecessary files from build directory...$(NC)"
	@cd $(BUILD_DIR) && rm -rf README.md AGENTS.md docs error-report.md .agents .git Makefile tools test-results playwright-report .env.sample .gitignore Dockerfile .env.sample .gitignore docker-compose.yml docker-compose.integration.yml codeception.yml Dockerfile loadenv.sh Makefile package.json package-lock.json playwright.config.ts .php-cs-fixer.cache .php-cs-fixer.dist.php .phpunit.result.cache .travis.yml phpunit.xml psalm.xml .DS_STORE .svnignore .vscode loadenv.sh
	@rm -rf $(BUILD_DIR)/vendor/bluem-development/bluem-php/examples $(BUILD_DIR)/vendor/bluem-development/bluem-php/tests $(BUILD_DIR)/vendor/bluem-development/bluem-php/.github
	@rm -rf $(BUILD_DIR)/vendor/bluem-development/bluem-php/.githooks
	@rm -f $(BUILD_DIR)/vendor/bluem-development/bluem-php/.env.example
	@rm $(BUILD_DIR)/build.env
	@rm -f $(BUILD_DIR)/vendor/bluem-development/bluem-php/.gitignore
	@rm -f $(BUILD_DIR)/vendor/bluem-development/bluem-php/AGENTS.md $(BUILD_DIR)/vendor/bluem-development/bluem-php/Makefile $(BUILD_DIR)/vendor/bluem-development/bluem-php/README.md $(BUILD_DIR)/vendor/bluem-development/bluem-php/RELEASING.md $(BUILD_DIR)/vendor/bluem-development/bluem-php/v2-api-plan.md $(BUILD_DIR)/vendor/bluem-development/bluem-php/changelog.md $(BUILD_DIR)/vendor/bluem-development/bluem-php/composer.json $(BUILD_DIR)/vendor/bluem-development/bluem-php/composer.lock $(BUILD_DIR)/vendor/bluem-development/bluem-php/phpcs.xml $(BUILD_DIR)/vendor/bluem-development/bluem-php/phpcs.xml.dist $(BUILD_DIR)/vendor/bluem-development/bluem-php/phpunit.xml $(BUILD_DIR)/vendor/bluem-development/bluem-php/rector.php
	@rm -f $(BUILD_DIR)/vendor/robrichards/xmlseclibs/CHANGELOG.txt $(BUILD_DIR)/vendor/robrichards/xmlseclibs/README.md $(BUILD_DIR)/vendor/robrichards/xmlseclibs/composer.json $(BUILD_DIR)/vendor/robrichards/xmlseclibs/phpunit.xml
	@rm -rf $(BUILD_DIR)/vendor/robrichards/xmlseclibs/.github
	@rm -rf $(BUILD_DIR)/vendor/selective/xmldsig/.github
	@cd "$(BUILD_DIR)/vendor/paragonie/random_compat" && rm -rf build-phar.sh dist other psalm-autoload.php psalm.xml
	@cd "$(BUILD_DIR)/vendor/phpseclib/phpseclib" && rm -f BACKERS.md SECURITY.md VERSIONING.md
	@rm -rf "$(BUILD_DIR)/vendor/sentry/sentry/scripts"
	@rm -f "$(BUILD_DIR)/vendor/sentry/sentry/CONTRIBUTING.md" "$(BUILD_DIR)/vendor/sentry/sentry/analysis-baseline.toml" "$(BUILD_DIR)/vendor/sentry/sentry/mago.toml"
	@find $(BUILD_DIR)/vendor -depth \( -type d \( -name .github -o -name docs -o -name examples -o -name tests \) -o -type f \( -name '.*' -o -name AGENTS.md -o -name README.md -o -name RELEASING.md -o -name v2-api-plan.md -o -name Makefile -o -name changelog.md -o -name composer.json -o -name composer.lock -o -name phpcs.xml -o -name phpcs.xml.dist -o -name phpunit.xml -o -name rector.php \) \) -exec rm -rf {} +

add-tag:
	make check-tag
	@echo "$(BLUE)Copying files to SVN tag directory...$(NC)"
	@echo "Folder: $(SVN_DIR)/tags/$(PLUGIN_VERSION)"
	@if svn ls "$(SVN_URL)/tags/$(PLUGIN_VERSION)" > /dev/null 2>&1; then \
		echo "$(RED)SVN tag $(PLUGIN_VERSION) already exists and is immutable. Choose a new version.$(NC)"; \
		exit 1; \
	fi
	@if [ -e "$(SVN_DIR)/tags/$(PLUGIN_VERSION)" ]; then \
		echo "$(RED)Local tag path already exists. Start from a clean SVN working copy.$(NC)"; \
		exit 1; \
	fi
	@mkdir -p $(SVN_DIR)/tags/$(PLUGIN_VERSION)
	@cp -R $(BUILD_DIR)/ $(SVN_DIR)/tags/$(PLUGIN_VERSION)/

#add-tag-to-svn:
#	@echo "$(BLUE)Adding new tag $(PLUGIN_VERSION) to SVN repository...$(NC)"
#	@#cd $(SVN_DIR)/tags/$(PLUGIN_VERSION) && svn add --force * --auto-props --parents --depth infinity -q

#svn-commit:
#	@echo "$(BLUE)Committing new tag $(PLUGIN_VERSION) to SVN repository...$(NC)"
#	@#cd $(SVN_DIR)/tags/$(PLUGIN_VERSION) && svn commit -m "Tagging version $(PLUGIN_VERSION)"

update-trunk:
	@echo "$(BLUE)Also updating trunk files to  latest tag $(PLUGIN_VERSION)...$(NC)"
	if [ -d "$(SVN_DIR)/trunk" ]; then \
		find "$(SVN_DIR)/trunk" -mindepth 1 -maxdepth 1 -exec rm -rf {} +; \
	else \
		mkdir -p "$(SVN_DIR)/trunk"; \
	fi
	@cp -R $(BUILD_DIR)/* $(SVN_DIR)/trunk/.
	@echo "$(BLUE)Commit trunk to SVN to this latest tag $(PLUGIN_VERSION)...$(NC)"
	@echo "$(RED) Don't forget to actually commit to SVN now."

#	@cd $(SVN_DIR)/trunk && svn add --force * --auto-props --parents --depth infinity -q
#	@cd $(SVN_DIR)/trunk && svn commit -m "Updating trunk to version $(PLUGIN_VERSION)"

commit-to-svn:
	@echo "$(BLUE)Staging and committing tag and trunk together...$(NC)"
	svn add $(SVN_DIR)/tags/$(PLUGIN_VERSION) $(SVN_DIR)/trunk --force
	svn status $(SVN_DIR)
	svn commit $(SVN_DIR) -m "Release version $(PLUGIN_VERSION)"
	@echo "$(GREEN)Done!$(NC)"

.PHONY: release
release: commit-to-svn

clean-up:
	@echo "$(BLUE)Cleaning up...$(NC)"
	@#rm -rf $(BUILD_DIR)

copy-to-docker:
	make pre-deployment;
	@echo "$(BLUE)Copying all from build to docker/plugins/bluem directory...$(NC)"
	# create docker/plugins/bluem if it doesn't exist
	if [ ! -d "./docker/plugins/bluem" ]; then \
		mkdir -p "./docker/plugins/bluem"; \
	fi
	cp -r ./build/* ./docker/plugins/bluem/.


run-phpcs:
	vendor/bin/phpcs --standard=WordPress ./src bluem-*.php

run-phpcbf:
	vendor/bin/phpcbf --standard=WordPress ./src bluem-*.php

start-docker:
	docker-compose up -d
	sleep 1
	open http://localhost:8000/wp-admin/
