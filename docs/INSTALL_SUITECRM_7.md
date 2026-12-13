# Install the add-on in SuiteCRM 7.15

For SuiteCRM administrators. You do not need to write any code. SuiteCRM 8? Use the steps in the
[README](../README.md#1-install-the-add-on) instead.

## Before you start

| You need | Why |
|---|---|
| **SuiteCRM 7.15** (Community Edition) | The Module Loader refuses the add-on in SuiteCRM 7.14 and older. Tested with 7.15.2. |
| **A version of the add-on after 1.2.0** | Versions up to 1.2.0 install in SuiteCRM 8 only. |
| **PHP 8.2 or newer** | SuiteCRM 7.15 also runs on PHP 8.1; the add-on does not. |
| **PHP `curl` and `exec()` enabled** | The add-on sends its messages with `curl`, in a process of their own that `exec()` starts. |
| **An administrator's login** | Only an administrator can install and use the add-on. |

Not sure about PHP? Ask whoever runs your SuiteCRM.

## Install

1. Download **suitecrm-webhooks-X.Y.Z.zip** (X.Y.Z is the version) from the
   [latest release](https://github.com/konnekde/suitecrm-webhook-addon/releases/latest). Leave it zipped, and keep the
   file name.
2. Sign in to SuiteCRM as an administrator. Click the person at the top right, then **Admin**.

   ![SuiteCRM 7.15 with the menu behind the person at the top right open: Profile, Employees, Admin, Support Forum, About, Logout](screenshots/suitecrm-7/00-admin-menu.png)

3. Under *Admin Tools* click **Module Loader**. Click **Choose File**, pick the zip and click **Upload**.

   ![The Module Loader of SuiteCRM 7.15 with the add-on's zip chosen, before Upload is clicked](screenshots/suitecrm-7/01-module-loader-upload.png)

4. **konnek webhooks** is now in the lower list. Click **Install**. (**Delete Package** only removes the uploaded zip
   again; nothing is installed.)

   ![The Module Loader after the upload: konnek webhooks is in the lower list with the buttons Install and Delete Package](screenshots/suitecrm-7/02-module-loader-install.png)

5. SuiteCRM says "Ready To Install". Click **Commit**. When it is done, click **Back to Module Loader**.

   ![The Ready To Install screen with the Commit and Cancel buttons](screenshots/suitecrm-7/03-module-loader-commit.png)

6. **konnek webhooks** is now in the upper list, the installed extensions.

   ![The Module Loader's upper list, now showing konnek webhooks with the buttons Uninstall and Disable](screenshots/suitecrm-7/04-module-loader-installed.png)

## Check that it works

1. Open **Admin** again and scroll to the bottom. There is a new section, **konnek**, with three entries.

   ![The bottom of SuiteCRM 7.15's Admin page: the konnek section with Webhook subscriptions, Webhook deliveries and Webhook settings](screenshots/suitecrm-7/05-admin-konnek-section.png)

2. Click **Webhook subscriptions**. The list is still empty, with a **Create** link above it.

   ![The empty Webhook subscriptions list: "No subscriptions yet. Create one with the address, key and signing secret konnek showed you."](screenshots/suitecrm-7/06-subscriptions-empty.png)

## If SuiteCRM does not take the zip

| What happens | Why |
|---|---|
| After **Upload**, the add-on is not in the lower list | This SuiteCRM is older than 7.15, or the zip is version 1.2.0 or older. |
| Messages stay **Failed** with *"SuiteCRM could not send this message in the background."* | PHP may not use `exec()`. Ask whoever runs your SuiteCRM. |

## What next

From here on everything works as in SuiteCRM 8, and the README describes it. Its pictures show SuiteCRM 8, so the menu
around the screens looks different.

- [Create a subscription](../README.md#3-tell-suitecrm-what-to-report-create-a-subscription)
- [Send a test message](../README.md#4-check-the-connection-send-test-message)
- [Update to a newer version](../README.md#9-update-to-a-newer-version)
- [Back up and move your subscriptions](../README.md#10-back-up-and-move-your-subscriptions)
- [Remove the add-on](../README.md#11-remove-the-add-on): this deletes your subscriptions
