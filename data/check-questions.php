<?php
declare(strict_types=1);

// One customer question, a direct answer, an interpretation boundary and complementary checks.
return [
    'apple-carrier-lite' => [
        'How can I find the carrier on a locked iPhone before I buy it?',
        'Use the 15-digit IMEI to check SIM-Lock and Next Activation Policy together. If the policy names a network, ask that carrier about unlock eligibility before paying the seller.',
        'Does an activation policy prove which carrier sold the phone?',
        'No. A generic or reseller policy may not name a carrier. Ask for the original receipt instead of guessing from the model number.',
        ['apple-sim-lock','blacklist'],
    ],
    'apple-sim-lock' => [
        'Can I check if an iPhone is carrier locked without a SIM?',
        'Yes. Enter the IMEI for the SIM-lock status. If the phone is already set up, first look under Settings → General → About → Carrier Lock. “No SIM restrictions” means unlocked.',
        'Will this tell me which carrier to contact?',
        'This report answers locked or unlocked. Choose Apple Carrier Lite if you also need the activation policy. Neither check unlocks the device.',
        ['apple-carrier-lite','blacklist'],
    ],
    'free-imei-check' => [
        'What can I check for free with an IMEI?',
        'Check the number format and compare the model associated with the first eight digits with the phone in front of you. No sign-in is needed for this lookup.',
        'Does a matching model mean the phone is safe to buy?',
        'No. A copied IMEI can pass a checksum. Compare the device with the receipt and check network restrictions separately.',
        ['blacklist','apple-carrier-lite'],
    ],
    'blacklist' => [
        'How do I check if a used phone is blacklisted?',
        'Run a blacklist report for the IMEI you plan to use. A reported block is a reason to pause the purchase and ask the seller to resolve it with the reporting network.',
        'Can a clean result change after I buy the phone?',
        'Yes. Reports can arrive later. Keep the dated result and a receipt showing the device identifier. Check each IMEI separately on a dual-SIM phone.',
        ['free-imei-check','apple-sim-lock'],
    ],
    'apple-icloud-status' => [
        'Can I check whether Find My is on before buying an iPhone?',
        'Use the IMEI to request the Find My status. If it is on, ask the seller to remove the device from their account and demonstrate setup before you pay.',
        'Does Find My off mean the phone is unlocked for my SIM?',
        'No. Activation Lock and carrier restrictions are separate. Check Carrier Lock in Settings or use the SIM-lock report.',
        ['apple-icloud','apple-sim-lock'],
    ],
    'apple-icloud' => [
        'What is the difference between Find My on and Lost Mode?',
        'Find My can be enabled on a device in normal use. This report looks for the separate Clean or Lost indicator when available. Stop the purchase if the phone is marked lost.',
        'Does Clean mean that the previous owner has signed out?',
        'No. Check Find My separately and have the seller demonstrate that setup no longer requests their Apple Account.',
        ['apple-icloud-status','blacklist'],
    ],
    'apple-mdm' => [
        'How do I check a used iPhone for remote management?',
        'Look for an organization in Settings → General → VPN & Device Management. Use an MDM report for an additional enrollment check before accepting a company or school phone.',
        'Can this report remove Remote Management?',
        'No. Ask the organization to release the device and verify setup again. An empty profile list alone cannot rule out enrollment during setup.',
        ['apple-icloud-status','apple-basic'],
    ],
    'apple-warranty' => [
        'How can I check when iPhone coverage ends?',
        'Start with Apple coverage information. Use this IMEI report to compare available activation and warranty fields with the receipt and the coverage date shown on the phone.',
        'Does an earlier purchase date prove that a sealed iPhone was used?',
        'No. A date discrepancy alone cannot establish prior use. Ask for the original proof of purchase and resolve the discrepancy before the return period ends.',
        ['apple-basic','apple-carrier-lite'],
    ],
    'apple-basic' => [
        'Which iPhone should I check if the box and phone disagree?',
        'Start with the IMEI displayed on the phone. Compare the reported model and any replacement indicators with the label and ask the seller to document a mismatch.',
        'Can a model match prove every part is original?',
        'No. Review the parts and service history on the device where available and test the hardware in person.',
        ['apple-warranty','apple-full-gsx'],
    ],
    'apple-full-gsx' => [
        'When is a detailed Apple device history report useful?',
        'Use it to compare available sales, activation policy and replacement records when the seller’s paperwork conflicts with the device. Choose a smaller report for a single question.',
        'Does a missing repair entry rule out a repair?',
        'No. Independent repairs may be absent. Compare available records with the actual device and repair receipts.',
        ['apple-basic','apple-carrier-lite'],
    ],
    'samsung-info' => [
        'How do I check a used Galaxy phone before paying?',
        'Use Samsung Info to compare the model, market and available warranty details. For Knox Guard status, select the separate Samsung Knox Guard check on the homepage.',
        'Does Samsung Info include the Knox Guard check?',
        'The Samsung Info form requests device information. Choose the separate Knox Guard option to check Samsung Lock. Neither check removes a Google account lock.',
        ['samsung-knox','blacklist','free-imei-check'],
    ],
    'pixel-info' => [
        'Which Google Pixel variant am I buying?',
        'Compare the model details returned for the IMEI with the model in Settings and the listing. Ask your network to confirm compatibility for that variant.',
        'Will this confirm that my eSIM can activate?',
        'No. Ask the carrier to check the device and plan. A model match alone does not establish eligibility.',
        ['blacklist','free-imei-check'],
    ],
    'huawei-info' => [
        'How do I verify the model of an imported Huawei phone?',
        'Compare the model and any regional details returned for the IMEI with the retail label. A mismatch warrants checking the receipt and exact variant with the seller.',
        'Does the report show which apps are installed?',
        'No. Open the phone and test the apps and services you need before buying it.',
        ['blacklist','free-imei-check'],
    ],
    'xiaomi-status' => [
        'How can I check a used Xiaomi phone for a Mi Account lock?',
        'Request the account status by IMEI. If it indicates an account link, ask the owner to sign out and demonstrate setup before you accept the phone.',
        'Does a cleared Mi Account guarantee network access?',
        'No. The account link and network block are independent. Check the IMEI with the intended network.',
        ['blacklist','free-imei-check'],
    ],
];
