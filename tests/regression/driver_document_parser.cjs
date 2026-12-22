const assert = require('node:assert/strict');
const {parse, date} = require('../../public/js/driver-document-parser');
assert.equal(parse('KAO07 20210056789\nKAO07 20210056789', 'license').license_no, 'KA0720210056789');
assert.equal(parse('DRIVING LICENCE\nDL No: unreadable', 'license').license_no, '');
assert.equal(parse('DRIVING LICENCE\nVALID TILL unreadable', 'license').license_expiry_date, '');
const noisy = 'DL No. : MHIS20190012388';
const clear = 'DL No. : MH04 20190012345 DOI : 12/04/2019';
assert.equal(parse(noisy, 'license').license_no, '');
assert.equal(parse('DL No: MHO4 20190012345', 'license').license_no, '');
assert.equal(parse('MHOS 20190012345\nMHO4 20190012345', 'license').license_no, 'MH0420190012345');
assert.equal(parse('MHOS 20190012344\nMHO4 20190012345', 'license').license_no, '');
assert.equal(parse(noisy + '\n' + clear, 'license').license_no, 'MH0420190012345');
assert.equal(parse(clear + '\nDL No: MH0420190012388', 'license').license_no, '');
assert.equal(parse(clear + '\nDL No: MH0420190012388\n' + clear, 'license').license_no, 'MH0420190012345');
for (const state of 'GJ MH DL KA TN UP WB RJ KL TS AP PB HR BR OR OD UK UT'.split(' ')) {
 const actual = parse(`DRIVING LICENCE\nDL No: ${state}-01-2020-0012345\nName: AMIT PATEL\nFather Name: OTHER PERSON\nDOB: 01/01/1990\nValid Till: 31-12-2030`, 'license');
 assert.equal(actual.license_no, state + '0120200012345');
 assert.equal(actual.driver_name, 'AMIT PATEL');
 assert.equal(actual.license_expiry_date, '31/12/2030');
}
assert.equal(parse('Name\nAMIT PATEL\nValidity: 01/01/2020 to 01/01/2040', 'license').license_expiry_date, '01/01/2040');
assert.equal(parse('NT Valid: 01/01/2040\nTR Valid: 01/01/2030', 'license').license_expiry_date, '');
assert.equal(parse('Licence Number:\nRJ2720240098765\nValid Till: 31/12/2032', 'license').license_no, 'RJ2720240098765');
assert.equal(parse('Demo DL No. RJ27-DEMO-123456\nValid Till: 14/08/2036', 'license').license_no, 'RJ27DEMO123456');
assert.equal(parse('Licence Number: RJ2720240098765\nDate of Expiry\n31-Mar-32', 'license').license_expiry_date, '31/03/2032');
assert.equal(parse('Licence Number: RJ2720240098765\nValid Through: August 1, 2032', 'license').license_expiry_date, '01/08/2032');
assert.equal(parse('Valid Till: 31/12/2032\nValid Till: 31/12/2032\nValid Till: 30/11/2032', 'license').license_expiry_date, '31/12/2032');
assert.equal(parse(`Government of India
CRISTIANO RONALDO
DOB: 01/01/1990
9876 5432 1098`, 'aadhaar').child_name, 'CRISTIANO RONALDO');

const aadhaarDobGender = parse(`Government of India
ALEX STUDENT
DOB: 05/06/2015
Male
2345 6789 0123`, 'aadhaar');
assert.equal(aadhaarDobGender.child_name, 'ALEX STUDENT');
assert.equal(aadhaarDobGender.date_of_birth, '05/06/2015');
assert.equal(aadhaarDobGender.gender, 'Male');

const aadhaarNameWithNoise = parse(`Government of India
K K HUB
DOB: 01/01/1990
Some Random Colony
7002 7542 9745`, 'aadhaar');
assert.equal(aadhaarNameWithNoise.driver_name, 'K K HUB');

const aadhaarPrefersCompleteName = parse(`Government of India
Al Dhwani Devendrabhai
DOB: 28/05/1994
Raval Dhwani Devendrabhai
6300 9894 2309`, 'aadhaar');
assert.equal(aadhaarPrefersCompleteName.child_name, 'Raval Dhwani Devendrabhai');

const splitAddressAadhaar = parse(`Government of India
RAHUL SHARMA
DOB: 01/01/1990
Address: House 1, Street 2, Area 3, Ahmedabad, Gujarat 380001
2345 6789 0123`, 'aadhaar');
assert.equal(splitAddressAadhaar.address_1, 'House 1, Street 2, Area 3');
assert.equal(splitAddressAadhaar.address_2, 'Ahmedabad, Gujarat 380001');
assert.equal(splitAddressAadhaar.aadhaar_side, 'front');

const backSideAadhaar = parse(`Address: House 1, Street 2, Area 3, Ahmedabad, Gujarat 380001
2345 6789 0123`, 'aadhaar');
assert.equal(backSideAadhaar.aadhaar_side, 'back');

const cardWithVid = parse(`Government of India
Ritik Bohara
DOB: 17/09/2001
MALE
5091 5181 0061
VID: 9154 5715 6127 9347`, 'aadhaar');
assert.equal(cardWithVid.adher_no, '5091 5181 0061');
assert.equal(cardWithVid.father_name, 'Ritik Bohara');
assert.equal(cardWithVid.gender, 'Male');
assert.equal(parse('5091 5181 0061\n9154 5715 6127 9347', 'aadhaar').adher_no, '5091 5181 0061');
const leftAddress = parse(`Address:
S/O: Sohan Lal Ji, brahmano ka bass, ganthi,
Ganthi, Pali,
Rajasthan - 306703
5091 5181 0061
VID: 9154 5715 6127 9347`, 'aadhaar');
assert.equal(leftAddress.adher_no, '5091 5181 0061');
assert.equal(leftAddress.current_address, 'S/O Sohan Lal Ji, brahmano ka bass, ganthi, Ganthi, Pali, Rajasthan - 306703');
assert.equal(leftAddress.city, 'Pali');
const qrNoiseAddress = parse(`Address:
S/O Sohan Lal Ji, brahmano ka bass, ganthi, Ganthi, Pali, pears
oy, 5, 2, Aa, Rajasthan - 306703
Address:
S/O Sohan Lal Ji, brahmano ka bass, ganthi,
Ganthi, Pali,
Rajasthan - 306703
5091 5181 0061`, 'aadhaar');
assert.equal(qrNoiseAddress.current_address, leftAddress.current_address);
assert.equal(qrNoiseAddress.city, 'Pali');
const ahmadabadAddress = parse(`Address: S/O Sohan Lal Kishan Lalji Sain, HIRA NAGAR, SARKHEJ, Daskroi, Ahmadabad, Gujarat - 382210
2047 6132 9075`, 'aadhaar');
assert.equal(ahmadabadAddress.city, 'Ahmedabad');
assert.match(ahmadabadAddress.current_address, /Ahmadabad/);
for (const [city, state, pin] of [['Anand', 'Gujarat', '388001'], ['Mehsana', 'Gujarat', '384001'], ['Navi Mumbai', 'Maharashtra', '400703'], ['Tirupati', 'Andhra Pradesh', '517501']]) {
    const scanned = parse(`Address: House 12, Lake Road, ${city}, ${state} ${pin}\n2345 6789 0123`, 'aadhaar');
    assert.equal(scanned.city, city, 'Cities outside the predefined list must be read from the address');
}

const completeAddress = 'C/O Ramesh Patel, 12, Lotus Apartment, Block B, Second Floor, Lake Road, Near School, Navrangpura, Ahmedabad, Gujarat 380009';
const multilineAddress = parse(`Address: Lotus Apartment
Ahmedabad
Address:
C/O: Ramesh Patel
12
Lotus Apartment
Block B
Second Floor
Lake Road
Near School
Navrangpura
Ahmedabad
Gujarat 380009
www.uidai.gov.in
2345 6789 0123`, 'aadhaar');
assert.equal(multilineAddress.current_address, completeAddress);
assert.equal([multilineAddress.address_1, multilineAddress.address_2].filter(Boolean).join(', '), completeAddress);
assert.equal(multilineAddress.pincode, '380009');

const unreadableAadhaarSide = parse(`Government of India
RAHUL SHARMA
2345 6789 0123`, 'aadhaar');
assert.equal(unreadableAadhaarSide.aadhaar_side, 'unknown');

const insuranceVehicle = parse(`POLICY NO 300112345678
Vehicle Number: GJ-01-AB-1234
Policy End Date 30/11/2031`, 'vehicle-insurance');
assert.equal(insuranceVehicle.document_vehicle_number, 'GJ01AB1234');

const insurancePolicyHolderNoise = parse(`Policy No US151741POLICYHOLDER
Policy End Date 30/11/2031`, 'vehicle-insurance');
assert.equal(insurancePolicyHolderNoise.insurance_number, 'US151741');

const insurancePolicyHolderWithSpace = parse(`Policy Number: US151741 POLICY HOLDER
Policy End Date 30/11/2031`, 'vehicle-insurance');
assert.equal(insurancePolicyHolderWithSpace.insurance_number, 'US151741');

const insuranceHeadingBeforeProvisions = parse(`INSURANCE
PROVISIONS 14 CLAIM PROVISIONS 15
Policy Number: US151741
Policy End Date 30/11/2031`, 'vehicle-insurance');
assert.equal(insuranceHeadingBeforeProvisions.insurance_number, 'US151741');

const insurancePolicyProvisionsAfterRealNumber = parse(`Policy Number DEMO-MOTOR-2026-123456
Policy Provisions 14 Claim Provisions 15
Policy End Date 30/11/2031`, 'vehicle-insurance');
assert.equal(insurancePolicyProvisionsAfterRealNumber.insurance_number, 'DEMOMOTOR2026123456');

const shortPolicyBeforeProvisions = parse(`Policy Number: US151741
Policy Provisions14ClaimProvisions15
Policy End Date 30/11/2031`, 'vehicle-insurance');
assert.equal(shortPolicyBeforeProvisions.insurance_number, 'US151741');

const multilineInsurancePeriod = parse(`Policy No: MULTI12345
Period of Insurance
From 01/01/2026
To Midnight of
31/12/2026`, 'vehicle-insurance');
assert.equal(multilineInsurancePeriod.insurance_expiry_date, '31/12/2026');

const shortYearInsuranceExpiry = parse(`Policy No: SHORT12345
Expiry Date: 31-Dec-27`, 'vehicle-insurance');
assert.equal(shortYearInsuranceExpiry.insurance_expiry_date, '31/12/2027');

const insuranceDateFallback = parse(`Policy No: FALLBACK12345
Issued 05/01/2026
Coverage closes 04/01/2027`, 'vehicle-insurance');
assert.equal(insuranceDateFallback.insurance_expiry_date, '', 'Unlabelled dates must not be guessed as expiry');

const monthFirstInsuranceDates = parse(`Policy Number: US151741
Policy Effective Date: August 1, 2013
Policy Expiration Date: August 1, 2014`, 'vehicle-insurance');
assert.equal(monthFirstInsuranceDates.insurance_number, 'US151741');
assert.equal(monthFirstInsuranceDates.insurance_expiry_date, '01/08/2014');
for (const heading of ['Prev Policy', 'Previous Policy', 'Prior Policy', 'Old Policy']) {
    const current = parse(`CERTIFICATE OF INSURANCE CUM POLICY SCHEDULE
Policy No: CURRENT123456 from 04/04/2026 to Midnight of 03/04/2027
${heading}: Different Insurer (Pol No: OLD123456789012345678 Expiry Date: 03/04/2030)`, 'vehicle-insurance');
    assert.equal(current.insurance_number, 'CURRENT123456');
    assert.equal(current.insurance_expiry_date, '03/04/2027', 'Previous policy must never supply current expiry, even if later');
}
const previousOnlyDate = parse('Policy No: CURRENT123456\nPrev Policy: Expiry Date 03/04/2026', 'vehicle-insurance');
assert.equal(previousOnlyDate.insurance_expiry_date, '', 'Do not fall back to previous-policy expiry');

const pincodeFallbackAadhaar = parse(`Government of India
RAVI KUMAR
DOB: 01/01/1990
Address: House 12, Raje Bazar Road, Near School, 800014
2345 6789 0123`, 'aadhaar');
assert.equal(pincodeFallbackAadhaar.pincode, '800014');
assert.equal(pincodeFallbackAadhaar.state, 'Bihar');
assert.equal(pincodeFallbackAadhaar.city, 'Patna');

const aadhaarNameWithLowercaseNoise = parse(`Government of India
b Kriti Kumari
DOB: 01/01/1990
2345 6789 0123`, 'aadhaar');
assert.equal(aadhaarNameWithLowercaseNoise.father_name, 'Kriti Kumari');
assert.equal(aadhaarNameWithLowercaseNoise.child_name, 'Kriti Kumari');

const garbledAddressAadhaar = parse(`Government of India
KRITI KUMARI
DOB: 01/01/1990
Address: gar Address, STETIAT HAT THTT, ones Corony, Raje Bazar By., 252/170
fore wt T, sng i i, FIAT, TZ4T, fazTT - 800014
2345 6789 0123`, 'aadhaar');
assert.equal(garbledAddressAadhaar.address_1, '');
assert.equal(garbledAddressAadhaar.address_2, '');
assert.equal(garbledAddressAadhaar.address_requires_manual_review, true);
assert.equal(garbledAddressAadhaar.pincode, '800014');
assert.equal(garbledAddressAadhaar.state, 'Bihar');
assert.equal(garbledAddressAadhaar.city, 'Patna');

const hindiAddressAadhaar = parse(`\u092d\u093e\u0930\u0924 \u0938\u0930\u0915\u093e\u0930
\u0930\u0935\u093f \u0915\u0941\u092e\u093e\u0930
\u091c\u0928\u094d\u092e \u0924\u093f\u0925\u093f 01/01/1990
\u092a\u0924\u093e: \u092e\u0915\u093e\u0928 12, \u0930\u093e\u091c\u0947 \u092c\u093e\u091c\u093e\u0930 \u0930\u094b\u0921, \u092a\u091f\u0928\u093e 800014
2345 6789 0123`, 'aadhaar');
assert.equal(hindiAddressAadhaar.pincode, '800014');
assert.equal(hindiAddressAadhaar.state, 'Bihar');
assert.equal(hindiAddressAadhaar.city, 'Patna');
assert.notEqual(hindiAddressAadhaar.address_1, '');
