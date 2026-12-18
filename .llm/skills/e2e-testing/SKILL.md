# E2E testing

Our suite of e2e tests is a major project asset.

These tests are designed to be detailed "regression" tests, i.e. they are typically developed once a feature is working as it should, and the idea is to "fix in stone" and catch any future deviation.

Tests are also useful as "demo" processes, allowing a developer to run a test to easily see how a feature works. There is usually no need to "clear up" after a test, in fact it is best to leave the full tested feature visible for inspection.

## Updating tests
If a test has started to fail, solving this should first determine if it is a genuine regression, or if the change is expected, i.e. is the current behaviour the new correct situation. If it is, then fixing the test should then require the new behaviour and not accept the old.

If a new feature is added (say a mode control), then a new test should be added - do not just update the old test to run in the new mode. We want tests of all modes.

## Lanes
We expect to have a large suite of tests, which will eventually need to be run in parallel "lanes" by separate runner machines or Laravel Cloud deployments.

A lane should match a feature or area, and be named appropriately. 

It should also be a goal that Playwright can run a number of lanes in parallel, when running on a single machine. Each parallel lane should have its own backend and database to ensure parallel operation. TBD how this to be achieved on single dev machine. Ask when you get here. 

## Seeding

A set of starting-point seeders will be needed, for example seeding a standard set of tenants with various users and roles that will be used to execute the functions.
Most lanes should be able to use the same base seed, which can be added to as features are added.
If there are seeders that take significant time, they can be enabled on a per-lane basis so all lanes do not take the time penalty.

## Testing architecture

### Use helper functions for test readability and maintainability

Build a library of helper functions that test specs call at various levels, e.g. helper openUserEditModal() might be used by helper addSkillToUser().

### Sequential test steps within describe() specs

Within a lane, tests are split into test spec files, each with a single describe(), which each cover some area of functionality.

Within each describe(), test.step() blocks perform individual tests, which will normally rely on sequential operation and preservation of state between steps.

This is to ensure efficient testing that tests the full app's real end-2-end sequences and state/data storage. For example a test spec userEditsProfile() might include steps:
 - open profile and check values expected
 - edit profile and save changes
 - close profile, check that app reflects the change (e.g. name)
 - log out and back in again, check that change persists
 - open profile, check values are expected.

This provides more real coverage than each step including its own starting fixture, and is fast because follow-on tests inherit full app state.

### Test spec types
For a given feature/lane, always have a 'basic' test that applies defaults, has the most simple setup and checks as many details as possible on the one setup. Kind of smoke test.

Then make test specs that focus on individual features.

## Testing principles

### Attention to detail
Try to make a balance between thoroughness and sensitivity. For example, make a focused "color" test that checks how color is rendered under different conditions, including not only the color settings but others (like grouping) that can affect color. But every single test does not have to include color as a parameter.

### Cover corner cases
Bugs are often hidden in corners were e.g. two features have been enabled at once, and there is a conflict.
