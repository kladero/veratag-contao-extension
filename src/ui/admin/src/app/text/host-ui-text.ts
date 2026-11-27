import type { SharedUiText } from './shared-ui-text'
export const contaoUiText: SharedUiText = {
  browserTitle: 'vera[tag] Contao | Kladero',
  welcomeIntro:
    'Welcome aboard! The vera[tag] Contao extension connects your Contao site to the vera[tag] platform to automatically serve language-aware AI content disclosures to your visitors.',
  welcomeHowItWorksHeading: 'How the vera[tag] Contao Extension Works',
  welcomeSynchronization:
    'Once you connect the vera[tag] Contao extension to the corresponding channel in the vera[tag] platform, the extension continuously synchronizes the AI content disclosures registered for that channel. It periodically pulls the latest disclosure data or, when push synchronization is configured, receives updates whenever relevant content disclosures change.',
  welcomeServing:
    'When a visitor requests a page on your site, the vera[tag] Contao extension delivers applicable AI content disclosures in the site’s primary language or the visitor’s preferred language, according to channel settings. Delivery requires complete disclosure information in the selected language.',
  overviewSiteContext:
    'Below are the details registered on the vera[tag] platform for this Contao site running the vera[tag] extension.',
  setupMissingKey:
    'The vera[tag] Contao extension is not fully configured because no API key for connecting to the vera[tag] platform has been saved.',
  setupConnectInstruction:
    'To connect this Contao site and the vera[tag] platform, follow the setup instructions on the vera[tag] dashboard.',
  pullKeyPurpose:
    'A Pull Synchronization API Key is unique to a specific channel and allows the vera[tag] Contao extension to securely retrieve channel data from the vera[tag] platform. After successful site verification, the key is issued in the vera[tag] dashboard.',
  pullKeyRequired:
    'Configuring this API key is required because pull synchronization is the default method used by the vera[tag] Contao extension to retrieve channel data.',
  pullKeyOnSave:
    'Once you save the Pull Synchronization API Key, the vera[tag] Contao extension begins synchronizing the corresponding channel at regular intervals.',
  verificationHostedNote:
    'This verification file must remain publicly accessible because vera[tag] periodically retrieves it to verify continued administrative access to this Contao site.',
  verificationConnectInstruction:
    'To connect this Contao site to vera[tag], verify administrative access by hosting the token file at /.well-known/veratag-verify-[TOKEN].txt and placing the same token in its contents. Obtain the token from your channel settings in the vera[tag] dashboard.',
  verificationAutoCreate:
    'Enter your token and let the vera[tag] Contao extension create the file under /.well-known/, or create and host the verification file manually.',
  verificationKeepAccessNote:
    'The file must stay publicly accessible so vera[tag] can verify continuing administrative access to this Contao site.',
  contentOverviewIntro:
    'All content items registered in the local database of the vera[tag] Contao extension are listed here and kept synchronized with the vera[tag] platform.',
  contentOverviewEmpty:
    'The local database of the vera[tag] Contao extension currently contains no content matching these filters.',
  renderCacheIntro:
    'The vera[tag] Contao extension stores the vera[tag] render engine locally. Required script versions are downloaded for frontend delivery.',
  renderCacheUsage: 'The render scripts used by the vera[tag] Contao extension are listed below.',
  syncPullIntro:
    'The vera[tag] Contao extension regularly retrieves data from the vera[tag] platform, including disclosures and channel settings.',
  syncPullMissingKey:
    'Connect the vera[tag] Contao extension by configuring a Pull Synchronization API Key in Settings.',
  syncPullNextRun: 'The vera[tag] Contao extension will perform the next pull synchronization at',
  syncPushIntro:
    'The vera[tag] platform sends updates to the vera[tag] Contao extension, which applies them to its local database.',
  pushSecretSiteScope:
    'A Push Synchronization API Key is unique to a specific vera[tag] Contao extension installation.',
  pushReceivingUrlIntro:
    'The vera[tag] platform pushes data to this Contao site at the following URL.',
  languageSitePreferred:
    'Site-preferred: Serves AI content disclosures in your Contao page’s primary language.',
  languageFallbackExplanation:
    'The configured fallback applies when disclosure information is unavailable in the Contao page’s primary language.',
  resetDialogTitle: 'Remove extension connection?',
  resetDialogBody:
    'This removes the connection and push synchronization configuration and permanently deletes all locally stored vera[tag] disclosures and API keys on this Contao site. The extension will be reset. This cannot be undone. Data on the vera[tag] platform is not deleted, except for its push configuration.',
  resetSuccess:
    'Successfully removed the connection between this vera[tag] Contao extension and the vera[tag] platform, including the push synchronization configuration on the platform.',
  resetRemoteWarning:
    'The connection was removed from this vera[tag] Contao extension, but the vera[tag] platform did not confirm the corresponding removal. No data was removed from the vera[tag] platform.',
  resetFailure: 'Failed to remove the connection from this vera[tag] Contao extension.',
  resetHeading: 'Remove Extension Connection to the vera[tag] Platform',
  resetIntro:
    'Remove the connection between this vera[tag] Contao extension and the vera[tag] platform, including the push synchronization configuration.',
  resetDataDeletion:
    'All locally stored vera[tag] disclosures and API keys will be deleted from this Contao site, and the extension will return to its initial state.',
  resetRemoteCaveat:
    'Except for push synchronization configuration, this action does not delete data from the vera[tag] platform. Only this Contao site’s connection and local data are removed.',
  resetReconnect:
    'To reconnect the vera[tag] Contao extension, configure a new Pull Synchronization API Key.',
  resetButton: 'Remove extension connection',
  mockPushEndpointDescription: 'The Contao push endpoint uses bearer-secret authentication.',
  debugCurrentServerTime: 'Current Contao Server Time',
  hostExtensionTerm: 'extension',
  hostSiteTerm: 'Contao site',
}
